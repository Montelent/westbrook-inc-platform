<?php

namespace App\Services;

use App\Models\TradeExecutionFillReport;
use App\Models\TradeExecutionSettlementReport;
use App\Models\TradeExecutionSettlementReview;
use App\Models\TradeOrderInstruction;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TradeExecutionSettlementService
{
    public function record(array $input, string $fillUuid, User $actor, Request $request): TradeExecutionSettlementReport
    {
        $this->authorize($actor, 'trading.settlements.record');
        $data = validator($input, [
            'settlement_reference' => ['required', 'string', 'min:2', 'max:180'],
            'status' => ['required', 'in:settled,failed'],
            'settlement_date' => ['nullable', 'date'],
            'gross_amount' => ['required', 'numeric', 'gte:0', 'decimal:0,12'],
            'fee_amount' => ['nullable', 'numeric', 'gte:0', 'decimal:0,12'],
            'net_cash_amount' => ['required', 'numeric', 'gte:0', 'decimal:0,12'],
            'currency_code' => ['required', 'string', 'size:3', 'exists:currencies,code'],
            'source_type' => ['required', 'in:manual,statement'],
            'source_reference' => ['required', 'string', 'min:2', 'max:180'],
            'payload_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ])->validate();

        return DB::transaction(function () use ($data, $fillUuid, $actor, $request): TradeExecutionSettlementReport {
            $fill = TradeExecutionFillReport::query()->where('uuid', $fillUuid)->firstOrFail();
            $order = TradeOrderInstruction::query()->lockForUpdate()->findOrFail($fill->trade_order_instruction_id);
            $fill = TradeExecutionFillReport::query()->with('review')->lockForUpdate()->findOrFail($fill->id);
            abort_unless($order->status === 'approved' && $fill->review?->decision === 'accepted', 422, 'Only independently accepted fills for approved orders can be reconciled.');
            abort_unless($fill->reported_by === $actor->id || $actor->can('trading.orders.management.read') || $actor->hasRole('super-admin'), 403);
            abort_unless($data['currency_code'] === $fill->quote_currency_code, 422, 'Settlement currency must match the accepted execution fill currency.');
            abort_unless($fill->fee_currency_code === null || $fill->fee_currency_code === $fill->quote_currency_code, 422, 'Cross-currency execution fees require a separate FX reconciliation and cannot be included in this settlement calculation.');
            if ($fill->fee_amount !== null && $data['status'] === 'settled') {
                $feeMatches = DB::selectOne('SELECT CASE WHEN ABS(CAST(? AS NUMERIC) - CAST(? AS NUMERIC)) <= 0.000000000001 THEN 1 ELSE 0 END AS matches', [$data['fee_amount'] ?? '0', (string) $fill->fee_amount])->matches;
                abort_unless((int) $feeMatches === 1, 422, 'Settlement fee must match the accepted fill report fee.');
            }
            abort_unless(! $fill->settlement()->exists(), 409, 'This execution fill already has a settlement report.');

            $fee = (string) ($data['fee_amount'] ?? '0');
            $grossMatches = DB::selectOne(
                'SELECT CASE WHEN ABS(CAST(? AS NUMERIC) - (CAST(? AS NUMERIC) * CAST(? AS NUMERIC))) <= 0.000000000001 THEN 1 ELSE 0 END AS matches',
                [$data['gross_amount'], (string) $fill->executed_quantity, (string) $fill->execution_price],
            )->matches;
            abort_unless((int) $grossMatches === 1, 422, 'Gross settlement amount must reconcile to the accepted fill quantity and execution price.');

            $direction = $order->side === 'buy' ? 'outflow' : 'inflow';
            if ($data['status'] === 'settled') {
                abort_unless(! empty($data['settlement_date']), 422, 'A settled report requires a settlement date.');
                $expectedNet = $order->side === 'buy'
                    ? DB::selectOne('SELECT CAST(? AS NUMERIC) + CAST(? AS NUMERIC) AS amount', [$data['gross_amount'], $fee])->amount
                    : DB::selectOne('SELECT CAST(? AS NUMERIC) - CAST(? AS NUMERIC) AS amount', [$data['gross_amount'], $fee])->amount;
                $netNonnegative = DB::selectOne('SELECT CASE WHEN CAST(? AS NUMERIC) >= 0 THEN 1 ELSE 0 END AS valid', [(string) $expectedNet])->valid;
                abort_unless((int) $netNonnegative === 1, 422, 'Fees cannot exceed sell-side gross settlement proceeds.');
                $netMatches = DB::selectOne(
                    'SELECT CASE WHEN ABS(CAST(? AS NUMERIC) - CAST(? AS NUMERIC)) <= 0.000000000001 THEN 1 ELSE 0 END AS matches',
                    [$data['net_cash_amount'], (string) $expectedNet],
                )->matches;
                abort_unless((int) $netMatches === 1, 422, 'Net cash amount does not reconcile to gross amount and same-currency fees.');
            } else {
                $netIsZero = DB::selectOne('SELECT CASE WHEN CAST(? AS NUMERIC) = 0 THEN 1 ELSE 0 END AS valid', [$data['net_cash_amount']])->valid;
                abort_unless((int) $netIsZero === 1, 422, 'A failed settlement must report zero net cash movement.');
            }

            if (! empty($data['settlement_date'])) {
                abort_unless($data['settlement_date'] >= $fill->executed_at->toDateString(), 422, 'Settlement date cannot precede the execution date.');
            }

            $settlement = TradeExecutionSettlementReport::create([
                'uuid' => (string) Str::uuid(),
                'execution_fill_report_id' => $fill->id,
                'settlement_reference' => trim($data['settlement_reference']),
                'status' => $data['status'],
                'settlement_date' => $data['settlement_date'] ?? null,
                'cash_movement_direction' => $direction,
                'gross_amount' => $data['gross_amount'],
                'fee_amount' => $fee,
                'net_cash_amount' => $data['net_cash_amount'],
                'currency_code' => $data['currency_code'],
                'source_type' => $data['source_type'],
                'source_reference' => trim($data['source_reference']),
                'payload_hash' => $data['payload_hash'],
                'reported_by' => $actor->id,
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.settlement.reported', 'External trade settlement report recorded for independent review; no cash or custody movement was initiated by this platform.', null, [
                'order_uuid' => $order->uuid,
                'fill_uuid' => $fill->uuid,
                'settlement_uuid' => $settlement->uuid,
                'settlement_reference' => $settlement->settlement_reference,
                'status' => $settlement->status,
                'cash_movement_direction' => $settlement->cash_movement_direction,
                'net_cash_amount' => (string) $settlement->net_cash_amount,
                'currency_code' => $settlement->currency_code,
            ]);

            if ($settlement->status === 'failed') {
                app(TradingOperationsExceptionService::class)->open('settlement_failed', 'critical', 'trade_execution_settlement_report', $settlement->uuid, 'External trade settlement failed', 'An externally reported trade settlement failed and requires operations investigation.', ['fill_uuid' => $fill->uuid, 'settlement_reference' => $settlement->settlement_reference, 'net_cash_amount' => (string) $settlement->net_cash_amount], $actor, $order, $order->portfolio, $request);
            }

            return $settlement;
        });
    }

    public function review(string $settlementUuid, string $decision, string $note, User $actor, Request $request): TradeExecutionSettlementReview
    {
        $this->authorize($actor, 'trading.settlements.review');
        abort_unless(in_array($decision, ['accept', 'quarantine'], true), 422);
        abort_unless(strlen(trim($note)) >= 8 && strlen($note) <= 1000, 422, 'A review note of at least 8 characters is required.');

        return DB::transaction(function () use ($settlementUuid, $decision, $note, $actor, $request): TradeExecutionSettlementReview {
            $settlement = TradeExecutionSettlementReport::query()->where('uuid', $settlementUuid)->firstOrFail();
            $fill = TradeExecutionFillReport::query()->with('review')->findOrFail($settlement->execution_fill_report_id);
            $order = TradeOrderInstruction::query()->lockForUpdate()->findOrFail($fill->trade_order_instruction_id);
            $settlement = TradeExecutionSettlementReport::query()->lockForUpdate()->findOrFail($settlement->id);
            abort_unless($actor->status === 'active', 403);
            abort_unless($fill->review?->decision === 'accepted' && $order->status === 'approved', 409, 'Settlement review requires an accepted fill on an approved order.');
            abort_unless($settlement->reported_by !== $actor->id, 403, 'The settlement reporter cannot review their own report.');
            abort_unless(! $settlement->review()->exists(), 409, 'This settlement report already has a final review.');

            $review = TradeExecutionSettlementReview::create([
                'uuid' => (string) Str::uuid(),
                'settlement_report_id' => $settlement->id,
                'decision' => $decision === 'accept' ? 'accepted' : 'quarantined',
                'note' => trim($note),
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.settlement.'.$review->decision, 'Independent settlement report review recorded.', null, [
                'order_uuid' => $order->uuid,
                'fill_uuid' => $fill->uuid,
                'settlement_uuid' => $settlement->uuid,
                'review_uuid' => $review->uuid,
                'decision' => $review->decision,
            ]);

            if ($review->decision === 'quarantined') {
                app(TradingOperationsExceptionService::class)->open('settlement_quarantined', 'high', 'trade_execution_settlement_review', $review->uuid, 'Settlement report quarantined', $note, ['settlement_uuid' => $settlement->uuid, 'order_reference' => $order->order_reference], $actor, $order, $order->portfolio, $request);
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
