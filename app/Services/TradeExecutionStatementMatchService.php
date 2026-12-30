<?php

namespace App\Services;

use App\Models\TradeExecutionFillReport;
use App\Models\TradeExecutionSettlementReport;
use App\Models\TradeExecutionStatementMatch;
use App\Models\TradeExecutionStatementMatchReview;
use App\Models\TradeOrderInstruction;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TradeExecutionStatementMatchService
{
    public function record(array $input, string $fillUuid, User $actor, Request $request): TradeExecutionStatementMatch
    {
        $this->authorize($actor, 'trading.statements.record');
        $data = validator($input, [
            'source_institution' => ['required', 'string', 'min:2', 'max:180'],
            'masked_account_reference' => ['required', 'string', 'min:3', 'max:64', 'regex:/^[*Xx0-9A-Za-z-]+$/', 'regex:/[*Xx]/'],
            'statement_reference' => ['required', 'string', 'min:2', 'max:180'],
            'statement_line_reference' => ['required', 'string', 'min:1', 'max:180'],
            'venue' => ['required', 'string', 'min:2', 'max:120'],
            'external_execution_reference' => ['required', 'string', 'min:2', 'max:180'],
            'side' => ['required', 'in:buy,sell'],
            'instrument_symbol' => ['required', 'string', 'min:1', 'max:48'],
            'executed_at' => ['required', 'date', 'before_or_equal:now'],
            'executed_quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,10'],
            'execution_price' => ['required', 'numeric', 'gt:0', 'decimal:0,12'],
            'currency_code' => ['required', 'string', 'size:3', 'exists:currencies,code'],
            'gross_amount' => ['required', 'numeric', 'gt:0', 'decimal:0,12'],
            'fee_amount' => ['nullable', 'numeric', 'gte:0', 'decimal:0,12'],
            'net_cash_amount' => ['required', 'numeric', 'gte:0', 'decimal:0,12'],
            'settlement_status' => ['required', 'in:settled,failed'],
            'settlement_date' => ['nullable', 'date'],
            'payload_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ])->validate();

        return DB::transaction(function () use ($data, $fillUuid, $actor, $request): TradeExecutionStatementMatch {
            $fill = TradeExecutionFillReport::query()->where('uuid', $fillUuid)->firstOrFail();
            $order = TradeOrderInstruction::query()->lockForUpdate()->findOrFail($fill->trade_order_instruction_id);
            $fill = TradeExecutionFillReport::query()->with('review')->lockForUpdate()->findOrFail($fill->id);
            $settlement = TradeExecutionSettlementReport::query()->with('review')->where('execution_fill_report_id', $fill->id)->lockForUpdate()->firstOrFail();
            abort_unless($order->status === 'approved' && $fill->review?->decision === 'accepted' && $settlement->review?->decision === 'accepted', 422, 'Official statement matching requires an independently accepted execution fill and settlement report.');
            abort_unless($fill->reported_by === $actor->id || $actor->can('trading.orders.management.read') || $actor->hasRole('super-admin'), 403);
            $acceptedMatchExists = TradeExecutionStatementMatch::query()->where('execution_fill_report_id', $fill->id)->whereHas('review', fn ($query) => $query->where('decision', 'accepted'))->exists();
            abort_unless(! $acceptedMatchExists, 409, 'An official statement line has already been accepted for this execution fill.');

            $reasons = [];
            if (strcasecmp(trim($data['venue']), $fill->venue) !== 0) $reasons[] = 'venue_mismatch';
            if (trim($data['external_execution_reference']) !== $fill->external_execution_reference) $reasons[] = 'execution_reference_mismatch';
            if ($data['side'] !== $order->side) $reasons[] = 'side_mismatch';
            if (strcasecmp(trim($data['instrument_symbol']), $order->instrument->symbol) !== 0) $reasons[] = 'instrument_mismatch';
            if ($data['currency_code'] !== $fill->quote_currency_code) $reasons[] = 'currency_mismatch';
            if ($data['settlement_status'] !== $settlement->status) $reasons[] = 'settlement_status_mismatch';

            $timeDifference = abs($fill->executed_at->diffInSeconds($data['executed_at']));
            if ($timeDifference > 60) $reasons[] = 'execution_time_mismatch';

            foreach ([
                ['statement_quantity', $data['executed_quantity'], (string) $fill->executed_quantity, '0.0000000001'],
                ['statement_price', $data['execution_price'], (string) $fill->execution_price, '0.000000000001'],
                ['statement_gross', $data['gross_amount'], (string) DB::selectOne('SELECT CAST(? AS NUMERIC) * CAST(? AS NUMERIC) AS amount', [(string) $fill->executed_quantity, (string) $fill->execution_price])->amount, '0.000000000001'],
                ['statement_fee', $data['fee_amount'] ?? '0', (string) $settlement->fee_amount, '0.000000000001'],
                ['statement_net_cash', $data['net_cash_amount'], (string) $settlement->net_cash_amount, '0.000000000001'],
            ] as [$label, $actual, $expected, $tolerance]) {
                $matches = DB::selectOne(
                    'SELECT CASE WHEN ABS(CAST(? AS NUMERIC) - CAST(? AS NUMERIC)) <= CAST(? AS NUMERIC) THEN 1 ELSE 0 END AS matches',
                    [(string) $actual, (string) $expected, $tolerance],
                )->matches;
                if ((int) $matches !== 1) $reasons[] = $label.'_mismatch';
            }

            if (($data['settlement_date'] ?? null) !== ($settlement->settlement_date?->toDateString())) {
                $reasons[] = 'settlement_date_mismatch';
            }

            $match = TradeExecutionStatementMatch::create([
                'uuid' => (string) Str::uuid(),
                'execution_fill_report_id' => $fill->id,
                'settlement_report_id' => $settlement->id,
                'source_institution' => trim($data['source_institution']),
                'masked_account_reference' => trim($data['masked_account_reference']),
                'statement_reference' => trim($data['statement_reference']),
                'statement_line_reference' => trim($data['statement_line_reference']),
                'venue' => trim($data['venue']),
                'external_execution_reference' => trim($data['external_execution_reference']),
                'side' => $data['side'],
                'instrument_symbol' => strtoupper(trim($data['instrument_symbol'])),
                'executed_at' => $data['executed_at'],
                'executed_quantity' => $data['executed_quantity'],
                'execution_price' => $data['execution_price'],
                'currency_code' => $data['currency_code'],
                'gross_amount' => $data['gross_amount'],
                'fee_amount' => $data['fee_amount'] ?? '0',
                'net_cash_amount' => $data['net_cash_amount'],
                'settlement_status' => $data['settlement_status'],
                'settlement_date' => $data['settlement_date'] ?? null,
                'match_status' => $reasons === [] ? 'matched' : 'mismatch',
                'mismatch_reasons' => $reasons,
                'payload_hash' => $data['payload_hash'],
                'reported_by' => $actor->id,
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.statement_match.'.$match->match_status, 'Official broker/custodian statement line reconciliation recorded.', null, [
                'order_uuid' => $order->uuid,
                'fill_uuid' => $fill->uuid,
                'settlement_uuid' => $settlement->uuid,
                'statement_match_uuid' => $match->uuid,
                'statement_reference' => $match->statement_reference,
                'statement_line_reference' => $match->statement_line_reference,
                'match_status' => $match->match_status,
                'mismatch_reasons' => $match->mismatch_reasons,
            ]);

            if ($match->match_status === 'mismatch') {
                app(TradingOperationsExceptionService::class)->open('statement_mismatch', 'high', 'trade_execution_statement_match', $match->uuid, 'Official statement line mismatch', 'An official statement line does not match the accepted fill and settlement evidence.', ['mismatch_reasons' => $match->mismatch_reasons, 'statement_reference' => $match->statement_reference, 'line_reference' => $match->statement_line_reference], $actor, $order, $order->portfolio, $request);
            }

            return $match;
        });
    }

    public function review(string $matchUuid, string $decision, string $note, User $actor, Request $request): TradeExecutionStatementMatchReview
    {
        $this->authorize($actor, 'trading.statements.review');
        abort_unless(in_array($decision, ['accept', 'quarantine'], true), 422);
        abort_unless(strlen(trim($note)) >= 8 && strlen($note) <= 1000, 422, 'A review note of at least 8 characters is required.');

        return DB::transaction(function () use ($matchUuid, $decision, $note, $actor, $request): TradeExecutionStatementMatchReview {
            $match = TradeExecutionStatementMatch::query()->where('uuid', $matchUuid)->firstOrFail();
            $fill = TradeExecutionFillReport::query()->with(['review', 'settlement.review'])->findOrFail($match->execution_fill_report_id);
            $order = TradeOrderInstruction::query()->lockForUpdate()->findOrFail($fill->trade_order_instruction_id);
            $match = TradeExecutionStatementMatch::query()->lockForUpdate()->findOrFail($match->id);
            abort_unless($actor->status === 'active', 403);
            abort_unless($fill->review?->decision === 'accepted' && $fill->settlement?->review?->decision === 'accepted' && $order->status === 'approved', 409);
            abort_unless($match->reported_by !== $actor->id, 403, 'The statement matcher cannot review their own match.');
            abort_unless(! $match->review()->exists(), 409, 'This statement match already has a final review.');

            if ($decision === 'accept') {
                abort_unless($match->match_status === 'matched' && $match->mismatch_reasons === [], 422, 'A mismatched statement line cannot be accepted.');
                $alreadyAccepted = TradeExecutionStatementMatch::query()
                    ->where('execution_fill_report_id', $fill->id)
                    ->whereHas('review', fn ($query) => $query->where('decision', 'accepted'))
                    ->exists();
                abort_unless(! $alreadyAccepted, 409, 'Another official statement line has already been accepted for this fill.');
            }

            $review = TradeExecutionStatementMatchReview::create([
                'uuid' => (string) Str::uuid(),
                'statement_match_id' => $match->id,
                'decision' => $decision === 'accept' ? 'accepted' : 'quarantined',
                'note' => trim($note),
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.statement_match.'.$review->decision, 'Independent official statement reconciliation review recorded.', null, [
                'order_uuid' => $order->uuid,
                'fill_uuid' => $fill->uuid,
                'statement_match_uuid' => $match->uuid,
                'review_uuid' => $review->uuid,
                'decision' => $review->decision,
            ]);

            if ($review->decision === 'quarantined') {
                app(TradingOperationsExceptionService::class)->open('statement_match_quarantined', 'high', 'trade_execution_statement_match_review', $review->uuid, 'Official statement match quarantined', $note, ['statement_match_uuid' => $match->uuid, 'order_reference' => $order->order_reference], $actor, $order, $order->portfolio, $request);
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
