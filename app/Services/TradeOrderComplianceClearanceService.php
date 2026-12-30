<?php

namespace App\Services;

use App\Models\TradeOrderComplianceClearance;
use App\Models\TradeOrderComplianceClearanceReview;
use App\Models\TradeOrderInstruction;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TradeOrderComplianceClearanceService
{
    private const REQUIRED_SCREENINGS = [
        'sanctions' => 'Sanctions and restricted-party screening',
        'restricted_instrument' => 'Instrument and restricted-list screening',
        'insider_restriction' => 'Insider and restricted-person controls',
        'market_abuse' => 'Market-abuse and dealing restriction screening',
    ];

    public function record(array $input, string $orderUuid, User $actor, Request $request): TradeOrderComplianceClearance
    {
        $this->authorize($actor, 'trading.compliance.clearance.record');
        $data = validator($input, [
            'screening_type' => ['required', 'in:sanctions,restricted_instrument,insider_restriction,market_abuse'],
            'decision' => ['required', 'in:clear,hold,escalate'],
            'source_type' => ['required', 'in:manual,approved_list,provider_report'],
            'source_reference' => ['required', 'string', 'min:2', 'max:180'],
            'findings_summary' => ['required', 'string', 'min:8', 'max:1000'],
            'payload_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'valid_until' => ['nullable', 'required_if:decision,clear', 'date', 'after:now'],
        ])->validate();

        return DB::transaction(function () use ($data, $orderUuid, $actor, $request): TradeOrderComplianceClearance {
            $order = TradeOrderInstruction::query()->lockForUpdate()->where('uuid', $orderUuid)->firstOrFail();
            abort_unless(in_array($order->status, ['draft', 'in_review'], true), 409, 'Compliance clearance can only be recorded for draft or submitted orders.');
            abort_unless($order->created_by !== $actor->id, 403, 'The order maker cannot create their own compliance clearance.');

            $clearance = TradeOrderComplianceClearance::create([
                'uuid' => (string) Str::uuid(),
                'trade_order_instruction_id' => $order->id,
                'screening_type' => $data['screening_type'],
                'decision' => $data['decision'],
                'source_type' => $data['source_type'],
                'source_reference' => trim($data['source_reference']),
                'findings_summary' => trim($data['findings_summary']),
                'payload_hash' => $data['payload_hash'],
                'valid_until' => $data['valid_until'] ?? null,
                'assessed_by' => $actor->id,
                'assessed_at' => now(),
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.compliance.clearance.recorded', 'Manual trade compliance screening evidence recorded for independent review.', null, [
                'order_uuid' => $order->uuid,
                'clearance_uuid' => $clearance->uuid,
                'screening_type' => $clearance->screening_type,
                'decision' => $clearance->decision,
                'source_reference' => $clearance->source_reference,
            ]);

            if ($clearance->decision !== 'clear') {
                app(TradingOperationsExceptionService::class)->open('compliance_clearance_'.$clearance->decision, 'high', 'trade_order_compliance_clearance', $clearance->uuid, 'Trade order compliance screening requires attention', $clearance->findings_summary, ['screening_type' => $clearance->screening_type, 'decision' => $clearance->decision], $actor, $order, $order->portfolio, $request);
            }

            return $clearance;
        });
    }

    public function review(string $clearanceUuid, string $decision, string $note, User $actor, Request $request): TradeOrderComplianceClearanceReview
    {
        $this->authorize($actor, 'trading.compliance.clearance.review');
        abort_unless(in_array($decision, ['accept', 'quarantine'], true), 422);
        abort_unless(strlen(trim($note)) >= 8 && strlen($note) <= 1000, 422, 'A review note of at least 8 characters is required.');

        return DB::transaction(function () use ($clearanceUuid, $decision, $note, $actor, $request): TradeOrderComplianceClearanceReview {
            $clearance = TradeOrderComplianceClearance::query()->where('uuid', $clearanceUuid)->firstOrFail();
            $order = TradeOrderInstruction::query()->lockForUpdate()->findOrFail($clearance->trade_order_instruction_id);
            $clearance = TradeOrderComplianceClearance::query()->lockForUpdate()->findOrFail($clearance->id);
            abort_unless($actor->status === 'active', 403);
            abort_unless($clearance->assessed_by !== $actor->id && $order->created_by !== $actor->id, 403, 'The assessor and order maker cannot review this clearance.');
            abort_unless(! $clearance->review()->exists(), 409, 'This compliance clearance already has a final review.');

            $review = TradeOrderComplianceClearanceReview::create([
                'uuid' => (string) Str::uuid(),
                'compliance_clearance_id' => $clearance->id,
                'decision' => $decision === 'accept' ? 'accepted' : 'quarantined',
                'note' => trim($note),
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.compliance.clearance.'.$review->decision, 'Independent trade compliance clearance review recorded.', null, [
                'order_uuid' => $order->uuid,
                'clearance_uuid' => $clearance->uuid,
                'review_uuid' => $review->uuid,
                'decision' => $review->decision,
            ]);

            if ($review->decision === 'quarantined') {
                app(TradingOperationsExceptionService::class)->open('compliance_clearance_quarantined', 'high', 'trade_order_compliance_clearance_review', $review->uuid, 'Trade order compliance evidence quarantined', $note, ['clearance_uuid' => $clearance->uuid, 'screening_type' => $clearance->screening_type], $actor, $order, $order->portfolio, $request);
            }

            return $review;
        });
    }

    public function assertReady(TradeOrderInstruction $order): void
    {
        $missing = [];
        foreach (self::REQUIRED_SCREENINGS as $type => $label) {
            $clearance = TradeOrderComplianceClearance::query()
                ->with('review')
                ->where('trade_order_instruction_id', $order->id)
                ->where('screening_type', $type)
                ->orderByDesc('assessed_at')
                ->orderByDesc('id')
                ->first();

            if (! $clearance
                || $clearance->decision !== 'clear'
                || $clearance->review?->decision !== 'accepted'
                || ! $clearance->valid_until
                || $clearance->valid_until->lte(now())
                || $clearance->review->reviewed_at->lt($clearance->assessed_at)) {
                $missing[] = $label;
            }
        }

        abort_unless($missing === [], 422, 'Trade compliance clearance is incomplete, held, quarantined or expired: '.implode('; ', $missing).'.');
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->hasPermissionTo($permission) || $actor->hasRole('super-admin'), 403);
        abort_unless($actor->status === 'active', 403);
    }
}
