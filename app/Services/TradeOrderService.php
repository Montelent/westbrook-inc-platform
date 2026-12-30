<?php

namespace App\Services;

use App\Models\MarketInstrument;
use App\Models\TradeOrderInstruction;
use App\Models\TraderMandateAssignment;
use App\Models\TraderProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TradeOrderService
{
    public function createOrder(array $input, User $actor, Request $request): TradeOrderInstruction
    {
        $this->authorize($actor, 'trading.orders.create');
        abort_unless($actor->status === 'active', 403);
        $data = validator($input, [
            'assignment_uuid' => ['required', 'uuid', 'exists:trader_mandate_assignments,uuid'],
            'instrument_uuid' => ['required', 'uuid', 'exists:market_instruments,uuid'],
            'side' => ['required', 'in:buy,sell'],
            'order_type' => ['required', 'in:market,limit'],
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,10'],
            'limit_price' => ['nullable', 'numeric', 'gt:0', 'decimal:0,12', 'required_if:order_type,limit', 'prohibited_if:order_type,market'],
            'validity' => ['required', 'in:day,gtc'],
        ])->validate();

        return DB::transaction(function () use ($data, $actor, $request): TradeOrderInstruction {
            $profile = TraderProfile::query()->lockForUpdate()->where('user_id', $actor->id)->firstOrFail();
            abort_unless($profile->status === 'approved', 403, 'An approved trader profile is required.');
            $assignment = TraderMandateAssignment::query()->lockForUpdate()->where('uuid', $data['assignment_uuid'])->firstOrFail();
            $instrument = MarketInstrument::query()->lockForUpdate()->where('uuid', $data['instrument_uuid'])->firstOrFail();
            $this->assertOrderScope($assignment, $profile, $instrument);

            $order = TradeOrderInstruction::create([
                'uuid' => (string) Str::uuid(),
                'order_reference' => 'WB-ORD-'.now()->format('ymd').'-'.strtoupper(Str::random(6)),
                'trader_profile_id' => $profile->id,
                'trader_mandate_assignment_id' => $assignment->id,
                'trading_mandate_id' => $assignment->trading_mandate_id,
                'portfolio_id' => $assignment->portfolio_id,
                'instrument_id' => $instrument->id,
                'side' => $data['side'],
                'order_type' => $data['order_type'],
                'quantity' => $data['quantity'],
                'limit_price' => $data['limit_price'] ?? null,
                'currency_code' => $instrument->quote_currency_code,
                'validity' => $data['validity'],
                'status' => 'draft',
                'created_by' => $actor->id,
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.order.created', 'Trade order instruction created as a draft; no external order was transmitted.', null, [
                'order_uuid' => $order->uuid,
                'order_reference' => $order->order_reference,
                'portfolio_uuid' => $assignment->portfolio->uuid,
                'mandate_uuid' => $assignment->mandate->uuid,
                'instrument_uuid' => $instrument->uuid,
                'side' => $order->side,
                'order_type' => $order->order_type,
                'quantity' => (string) $order->quantity,
                'currency_code' => $order->currency_code,
            ]);

            return $order;
        });
    }

    public function submitOrder(string $uuid, User $actor, Request $request): TradeOrderInstruction
    {
        $this->authorize($actor, 'trading.orders.create');

        return DB::transaction(function () use ($uuid, $actor, $request): TradeOrderInstruction {
            $order = TradeOrderInstruction::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($order->created_by === $actor->id && $order->status === 'draft', 403, 'Only the order maker may submit their draft.');
            $this->assertOrderScope($order->assignment()->lockForUpdate()->firstOrFail(), $order->traderProfile, $order->instrument);
            app(TradeOrderComplianceClearanceService::class)->assertReady($order);
            $order->forceFill(['status' => 'in_review', 'submitted_at' => now()])->save();

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.order.submitted', 'Trade order instruction submitted for independent review.', null, [
                'order_uuid' => $order->uuid,
                'order_reference' => $order->order_reference,
            ]);

            return $order;
        });
    }

    public function reviewOrder(string $uuid, string $decision, string $note, array $checklist, User $actor, Request $request): TradeOrderInstruction
    {
        $this->authorize($actor, 'trading.orders.approve');
        abort_unless($actor->status === 'active', 403);
        abort_unless(in_array($decision, ['approve', 'reject'], true), 422);
        abort_unless(strlen(trim($note)) >= 8 && strlen($note) <= 1000, 422, 'A review note of at least 8 characters is required.');

        $result = DB::transaction(function () use ($uuid, $decision, $note, $checklist, $actor, $request): array {
            $order = TradeOrderInstruction::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($order->status === 'in_review', 409, 'Only submitted order instructions can be reviewed.');
            abort_unless($order->created_by !== $actor->id, 403, 'The order maker cannot approve their own instruction.');

            if ($decision === 'approve') {
                foreach (['mandate_scope', 'cash_or_holdings', 'risk_limits', 'market_conditions', 'compliance_screening', 'settlement_readiness'] as $check) {
                    abort_unless(($checklist[$check] ?? false) === true, 422, 'All independent review checklist items must be confirmed before approval.');
                }
                $this->assertOrderScope($order->assignment()->lockForUpdate()->firstOrFail(), $order->traderProfile, $order->instrument);
                app(TradeOrderComplianceClearanceService::class)->assertReady($order);
                $assessment = app(TradeOrderPreTradeCheckService::class)->assess($order, $actor, $request);
                if ($assessment->decision !== 'passed') {
                    return ['order' => $order, 'assessment' => $assessment, 'riskAssessment' => null];
                }
                $riskAssessment = app(TradeOrderPreTradeRiskCheckService::class)->assess($order, $actor, $request);
                if ($riskAssessment->decision !== 'passed') {
                    return ['order' => $order, 'assessment' => $assessment, 'riskAssessment' => $riskAssessment];
                }
            } else {
                $riskAssessment = null;
                $assessment = null;
            }

            $order->forceFill([
                'status' => $decision === 'approve' ? 'approved' : 'rejected',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_note' => $note,
                'review_checklist' => $decision === 'approve' ? $checklist : null,
            ])->save();

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.order.'.$order->status, 'Independent trade order instruction review recorded; no external order was transmitted.', null, [
                'order_uuid' => $order->uuid,
                'order_reference' => $order->order_reference,
                'decision' => $order->status,
                'review_note' => $note,
                'review_checklist' => $order->review_checklist,
            ]);

            return ['order' => $order, 'assessment' => $assessment ?? null, 'riskAssessment' => $riskAssessment ?? null];
        });

        if ($result['assessment'] !== null && $result['assessment']->decision !== 'passed') {
            abort(422, 'Pre-trade approval blocked: '.$result['assessment']->summary.' ('.$result['assessment']->reason_code.').');
        }
        if ($result['riskAssessment'] !== null && $result['riskAssessment']->decision !== 'passed') {
            abort(422, 'Pre-trade risk approval blocked: '.$result['riskAssessment']->summary.' ('.$result['riskAssessment']->reason_code.').');
        }

        return $result['order'];
    }

    public function cancelOrder(string $uuid, string $reason, User $actor, Request $request): TradeOrderInstruction
    {
        abort_unless($actor->hasPermissionTo('trading.orders.cancel') || $actor->hasPermissionTo('trading.orders.approve') || $actor->hasRole('super-admin'), 403);
        abort_unless($actor->status === 'active', 403);
        abort_unless(strlen(trim($reason)) >= 8 && strlen($reason) <= 1000, 422, 'A cancellation reason of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $reason, $actor, $request): TradeOrderInstruction {
            $order = TradeOrderInstruction::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless(in_array($order->status, ['draft', 'in_review', 'approved'], true), 409, 'This order instruction cannot be cancelled.');
            abort_unless($order->created_by === $actor->id || $actor->hasPermissionTo('trading.orders.approve') || $actor->hasRole('super-admin'), 403);
            if ($order->status === 'approved') {
                $hasOpenFillReport = $order->executionFills()->whereDoesntHave('review', fn ($query) => $query->where('decision', 'quarantined'))->exists();
                abort_unless(! $hasOpenFillReport, 409, 'An approved order with accepted or pending external fill reports cannot be cancelled. Reconcile the execution reports first.');
            }

            $order->forceFill([
                'status' => 'cancelled',
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ])->save();

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.order.cancelled', 'Trade order instruction cancelled before any external execution.', null, [
                'order_uuid' => $order->uuid,
                'order_reference' => $order->order_reference,
                'reason' => $reason,
            ]);

            return $order;
        });
    }

    private function assertOrderScope(TraderMandateAssignment $assignment, TraderProfile $profile, MarketInstrument $instrument): void
    {
        $assignment->loadMissing(['mandate', 'portfolio']);
        abort_unless($assignment->status === 'active', 403, 'An active trader mandate assignment is required.');
        abort_unless($assignment->trader_profile_id === $profile->id && $profile->status === 'approved', 403);
        abort_unless($assignment->effective_from->toDateString() <= now()->toDateString()
            && ($assignment->effective_to === null || $assignment->effective_to->toDateString() >= now()->toDateString()), 403);
        abort_unless($assignment->mandate?->status === 'approved', 403);
        abort_unless($assignment->portfolio?->status === 'active', 403);
        abort_unless($instrument->is_active, 422, 'The selected instrument is inactive.');
        abort_unless(strlen($instrument->quote_currency_code) === 3, 422, 'The instrument quote currency is invalid.');

        $permitted = collect($assignment->mandate->permitted_instruments ?? [])
            ->map(fn ($value): string => strtolower(trim((string) $value)));
        $assetClass = strtolower($instrument->asset_class);
        $symbol = strtolower($instrument->symbol);
        $aliases = [
            'equity' => ['equities'],
            'fund' => ['funds'],
            'bond' => ['bonds', 'fixed_income', 'fixed income'],
            'index' => ['indices', 'indexes'],
            'fx_pair' => ['fx', 'fx_pairs', 'currency_pairs'],
            'commodity' => ['commodities'],
            'crypto' => ['cryptocurrencies', 'digital_assets'],
        ];
        $allowed = $permitted->contains($assetClass)
            || $permitted->contains($symbol)
            || collect($aliases[$assetClass] ?? [])->intersect($permitted)->isNotEmpty();
        abort_unless($allowed, 403, 'The instrument is outside the approved mandate.');
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->hasPermissionTo($permission) || $actor->hasRole('super-admin'), 403);
    }
}
