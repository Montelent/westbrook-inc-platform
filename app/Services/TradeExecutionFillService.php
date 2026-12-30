<?php

namespace App\Services;

use App\Models\TradeExecutionFillReport;
use App\Models\TradeExecutionFillReview;
use App\Models\TradeOrderInstruction;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TradeExecutionFillService
{
    public function record(array $input, string $orderUuid, User $actor, Request $request): TradeExecutionFillReport
    {
        $this->authorize($actor, 'trading.executions.record');
        $data = validator($input, [
            'venue' => ['required', 'string', 'min:2', 'max:120'],
            'external_execution_reference' => ['required', 'string', 'min:2', 'max:180'],
            'executed_quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,10'],
            'execution_price' => ['required', 'numeric', 'gt:0', 'decimal:0,12'],
            'quote_currency_code' => ['required', 'string', 'size:3', 'exists:currencies,code'],
            'fee_amount' => ['nullable', 'numeric', 'gte:0', 'decimal:0,10'],
            'fee_currency_code' => ['nullable', 'required_with:fee_amount', 'prohibited_without:fee_amount', 'string', 'size:3', 'exists:currencies,code'],
            'executed_at' => ['required', 'date', 'before_or_equal:now'],
            'settlement_date' => ['nullable', 'date', 'after_or_equal:executed_at'],
            'source_type' => ['required', 'in:manual,statement'],
            'source_reference' => ['required', 'string', 'min:2', 'max:180'],
            'payload_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ])->validate();

        return DB::transaction(function () use ($data, $orderUuid, $actor, $request): TradeExecutionFillReport {
            $order = TradeOrderInstruction::query()->lockForUpdate()->where('uuid', $orderUuid)->firstOrFail();
            abort_unless($order->status === 'approved', 422, 'Only internally approved instructions can receive an external fill report.');
            abort_unless($order->created_by === $actor->id || $actor->can('trading.orders.management.read') || $actor->hasRole('super-admin'), 403);
            abort_unless($data['quote_currency_code'] === $order->currency_code, 422, 'Execution currency must match the approved order currency.');

            $used = DB::table('trade_execution_fill_reports as fill')
                ->leftJoin('trade_execution_fill_reviews as review', 'review.execution_fill_report_id', '=', 'fill.id')
                ->where('fill.trade_order_instruction_id', $order->id)
                ->where(fn ($query) => $query->whereNull('review.id')->orWhere('review.decision', 'accepted'))
                ->selectRaw('COALESCE(SUM(fill.executed_quantity), 0) AS quantity')
                ->first()->quantity;

            $withinOrder = DB::selectOne(
                'SELECT CASE WHEN CAST(? AS NUMERIC) + CAST(? AS NUMERIC) <= CAST(? AS NUMERIC) THEN 1 ELSE 0 END AS within_order',
                [(string) $used, $data['executed_quantity'], (string) $order->quantity],
            )->within_order;
            abort_unless((int) $withinOrder === 1, 422, 'Reported fills would exceed the approved order quantity.');

            $fill = TradeExecutionFillReport::create([
                'uuid' => (string) Str::uuid(),
                'trade_order_instruction_id' => $order->id,
                'venue' => trim($data['venue']),
                'external_execution_reference' => trim($data['external_execution_reference']),
                'executed_quantity' => $data['executed_quantity'],
                'execution_price' => $data['execution_price'],
                'quote_currency_code' => $data['quote_currency_code'],
                'fee_amount' => $data['fee_amount'] ?? null,
                'fee_currency_code' => $data['fee_currency_code'] ?? null,
                'executed_at' => $data['executed_at'],
                'settlement_date' => $data['settlement_date'] ?? null,
                'source_type' => $data['source_type'],
                'source_reference' => trim($data['source_reference']),
                'payload_hash' => $data['payload_hash'],
                'reported_by' => $actor->id,
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.execution_fill.reported', 'An externally reported execution fill was recorded for independent verification; no trade was executed by this platform.', null, [
                'order_uuid' => $order->uuid,
                'order_reference' => $order->order_reference,
                'fill_uuid' => $fill->uuid,
                'venue' => $fill->venue,
                'external_execution_reference' => $fill->external_execution_reference,
                'executed_quantity' => (string) $fill->executed_quantity,
                'quote_currency_code' => $fill->quote_currency_code,
            ]);

            return $fill;
        });
    }

    public function review(string $fillUuid, string $decision, string $note, User $actor, Request $request): TradeExecutionFillReview
    {
        $this->authorize($actor, 'trading.executions.review');
        abort_unless($actor->status === 'active', 403);
        abort_unless(in_array($decision, ['accept', 'quarantine'], true), 422);
        abort_unless(strlen(trim($note)) >= 8 && strlen($note) <= 1000, 422, 'A review note of at least 8 characters is required.');

        return DB::transaction(function () use ($fillUuid, $decision, $note, $actor, $request): TradeExecutionFillReview {
            $fill = TradeExecutionFillReport::query()->where('uuid', $fillUuid)->firstOrFail();
            $order = TradeOrderInstruction::query()->lockForUpdate()->findOrFail($fill->trade_order_instruction_id);
            abort_unless($order->status === 'approved', 409, 'Only approved order instructions can receive fill review decisions.');
            $fill = TradeExecutionFillReport::query()->lockForUpdate()->findOrFail($fill->id);
            abort_unless($fill->reported_by !== $actor->id, 403, 'The execution reporter cannot review their own fill report.');
            abort_unless(! $fill->review()->exists(), 409, 'This execution fill report already has a final review.');

            if ($decision === 'accept') {
                $used = DB::table('trade_execution_fill_reports as fill')
                    ->leftJoin('trade_execution_fill_reviews as review', 'review.execution_fill_report_id', '=', 'fill.id')
                    ->where('fill.trade_order_instruction_id', $order->id)
                    ->where(fn ($query) => $query->whereNull('review.id')->orWhere('review.decision', 'accepted'))
                    ->selectRaw('COALESCE(SUM(fill.executed_quantity), 0) AS quantity')
                    ->first()->quantity;
                $withinOrder = DB::selectOne(
                    'SELECT CASE WHEN CAST(? AS NUMERIC) <= CAST(? AS NUMERIC) THEN 1 ELSE 0 END AS within_order',
                    [(string) $used, (string) $order->quantity],
                )->within_order;
                abort_unless((int) $withinOrder === 1, 422, 'Accepted and pending fill reports exceed the approved order quantity.');
            }

            $review = TradeExecutionFillReview::create([
                'uuid' => (string) Str::uuid(),
                'execution_fill_report_id' => $fill->id,
                'decision' => $decision === 'accept' ? 'accepted' : 'quarantined',
                'note' => trim($note),
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.execution_fill.'.$review->decision, 'Independent execution fill report review recorded.', null, [
                'order_uuid' => $order->uuid,
                'fill_uuid' => $fill->uuid,
                'review_uuid' => $review->uuid,
                'decision' => $review->decision,
            ]);

            if ($review->decision === 'quarantined') {
                app(TradingOperationsExceptionService::class)->open('execution_fill_quarantined', 'high', 'trade_execution_fill_review', $review->uuid, 'External execution fill quarantined', $note, ['fill_uuid' => $fill->uuid, 'order_reference' => $order->order_reference], $actor, $order, $order->portfolio, $request);
            }

            return $review;
        });
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->hasPermissionTo($permission) || $actor->hasRole('super-admin'), 403);
        abort_unless($actor->status === 'active', 403);
    }
}
