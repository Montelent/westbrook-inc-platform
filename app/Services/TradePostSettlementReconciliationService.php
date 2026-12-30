<?php

namespace App\Services;

use App\Models\PortfolioCashAccount;
use App\Models\TradeExecutionFillReport;
use App\Models\TradeExecutionSettlementReport;
use App\Models\TradeExecutionStatementMatch;
use App\Models\TradePostSettlementReconciliation;
use App\Models\TradePostSettlementReconciliationReview;
use App\Models\TradeOrderInstruction;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TradePostSettlementReconciliationService
{
    public function __construct(
        private readonly PortfolioPositionSnapshotService $positions,
        private readonly PortfolioCashService $cash,
    ) {}

    public function record(array $input, string $statementMatchUuid, User $actor, Request $request): TradePostSettlementReconciliation
    {
        $this->authorize($actor, 'trading.post_settlement.record');
        abort_unless($actor->hasPermissionTo('portfolio.positions.record') || $actor->hasRole('super-admin'), 403);
        abort_unless($actor->hasPermissionTo('portfolio.cash.record') || $actor->hasRole('super-admin'), 403);

        $data = validator($input, [
            'cash_account_uuid' => ['required', 'uuid', 'exists:portfolio_cash_accounts,uuid'],
            'position_as_of_date' => ['required', 'date', 'before_or_equal:today'],
            'position_quantity' => ['required', 'numeric', 'gte:0', 'decimal:0,10'],
            'book_cost_amount' => ['nullable', 'numeric', 'gte:0', 'decimal:0,8'],
            'book_cost_currency_code' => ['nullable', 'required_with:book_cost_amount', 'prohibited_without:book_cost_amount', 'string', 'size:3', 'exists:currencies,code'],
            'cash_as_of_at' => ['required', 'date', 'before_or_equal:now'],
            'ledger_balance' => ['required', 'numeric', 'decimal:0,10'],
            'available_balance' => ['required', 'numeric', 'gte:0', 'decimal:0,10'],
            'source_reference' => ['required', 'string', 'min:2', 'max:160'],
            'position_payload_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'cash_payload_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ])->validate();

        return DB::transaction(function () use ($data, $statementMatchUuid, $actor, $request): TradePostSettlementReconciliation {
            $match = TradeExecutionStatementMatch::query()->where('uuid', $statementMatchUuid)->firstOrFail();
            $fill = TradeExecutionFillReport::query()->with(['review', 'settlement.review'])->findOrFail($match->execution_fill_report_id);
            $order = $fill->order()->lockForUpdate()->firstOrFail();
            $settlement = TradeExecutionSettlementReport::query()->with('review')->lockForUpdate()->findOrFail($match->settlement_report_id);
            $match = TradeExecutionStatementMatch::query()->with('review')->lockForUpdate()->findOrFail($match->id);
            abort_unless($order->status === 'approved' && $fill->review?->decision === 'accepted' && $settlement->status === 'settled' && $settlement->review?->decision === 'accepted' && $match->match_status === 'matched' && $match->review?->decision === 'accepted', 422, 'Post-settlement reconciliation requires an accepted fill, settlement and official statement match.');
            abort_unless($fill->reported_by === $actor->id || $actor->can('trading.orders.management.read') || $actor->hasRole('super-admin'), 403);
            abort_unless(! TradePostSettlementReconciliation::query()->where('statement_match_id', $match->id)->exists(), 409, 'This accepted statement match already has a portfolio reconciliation record.');

            $account = PortfolioCashAccount::query()->lockForUpdate()->where('uuid', $data['cash_account_uuid'])->firstOrFail();
            $portfolio = $order->portfolio()->lockForUpdate()->firstOrFail();
            abort_unless($account->portfolio_id === $portfolio->id && $account->currency_code === $settlement->currency_code, 422, 'Cash account must belong to the order portfolio and use the settlement currency.');
            abort_unless($account->account_reference_masked === $match->masked_account_reference, 422, 'Masked custodian account reference must match the accepted official statement line.');

            if ($settlement->settlement_date !== null) {
                abort_unless($data['position_as_of_date'] >= $settlement->settlement_date->toDateString(), 422, 'Position snapshot date cannot precede settlement.');
                abort_unless(substr($data['cash_as_of_at'], 0, 10) >= $settlement->settlement_date->toDateString(), 422, 'Cash balance snapshot date cannot precede settlement.');
            }

            $sourceReference = trim($data['source_reference']);
            $positionSnapshot = $this->positions->record([
                'instrument_uuid' => $order->instrument->uuid,
                'as_of_date' => $data['position_as_of_date'],
                'quantity' => $data['position_quantity'],
                'book_cost_amount' => $data['book_cost_amount'] ?? null,
                'book_cost_currency_code' => $data['book_cost_currency_code'] ?? null,
                'source_type' => 'custodian',
                'source_reference' => $sourceReference,
                'payload_hash' => $data['position_payload_hash'],
            ], $portfolio->uuid, $actor, $request);

            $cashSnapshot = $this->cash->recordSnapshot([
                'as_of_at' => $data['cash_as_of_at'],
                'ledger_balance' => $data['ledger_balance'],
                'available_balance' => $data['available_balance'],
                'source_type' => 'statement',
                'source_reference' => $sourceReference,
                'payload_hash' => $data['cash_payload_hash'],
            ], $account->uuid, $actor, $request);

            $reconciliation = TradePostSettlementReconciliation::create([
                'uuid' => (string) Str::uuid(),
                'execution_fill_report_id' => $fill->id,
                'settlement_report_id' => $settlement->id,
                'statement_match_id' => $match->id,
                'portfolio_id' => $portfolio->id,
                'cash_account_id' => $account->id,
                'position_snapshot_id' => $positionSnapshot->id,
                'cash_balance_snapshot_id' => $cashSnapshot->id,
                'source_reference' => $sourceReference,
                'recorded_by' => $actor->id,
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.post_settlement.recorded', 'Actual post-settlement portfolio position and cash snapshots were recorded for independent review.', null, [
                'reconciliation_uuid' => $reconciliation->uuid,
                'order_uuid' => $order->uuid,
                'fill_uuid' => $fill->uuid,
                'settlement_uuid' => $settlement->uuid,
                'statement_match_uuid' => $match->uuid,
                'position_snapshot_uuid' => $positionSnapshot->uuid,
                'cash_snapshot_uuid' => $cashSnapshot->uuid,
                'cash_account_uuid' => $account->uuid,
            ]);

            return $reconciliation;
        });
    }

    public function review(string $reconciliationUuid, string $decision, string $note, User $actor, Request $request): TradePostSettlementReconciliationReview
    {
        $this->authorize($actor, 'trading.post_settlement.review');
        abort_unless(in_array($decision, ['accept', 'quarantine'], true), 422);
        abort_unless(strlen(trim($note)) >= 8 && strlen($note) <= 1000, 422, 'A review note of at least 8 characters is required.');

        return DB::transaction(function () use ($reconciliationUuid, $decision, $note, $actor, $request): TradePostSettlementReconciliationReview {
            $reconciliation = TradePostSettlementReconciliation::query()->with([
                'positionSnapshot.review',
                'cashBalanceSnapshot.review',
                'statementMatch.review',
                'fill.order',
            ])->where('uuid', $reconciliationUuid)->firstOrFail();
            $order = TradeOrderInstruction::query()->lockForUpdate()->findOrFail($reconciliation->fill->trade_order_instruction_id);
            $reconciliation = TradePostSettlementReconciliation::query()->lockForUpdate()->findOrFail($reconciliation->id);
            abort_unless($actor->status === 'active', 403);
            abort_unless($reconciliation->recorded_by !== $actor->id, 403, 'The reconciliation recorder cannot review their own record.');
            abort_unless(! $reconciliation->review()->exists(), 409, 'This post-settlement reconciliation already has a final review.');

            if ($decision === 'accept') {
                abort_unless($order->status === 'approved'
                    && $reconciliation->statementMatch->match_status === 'matched'
                    && $reconciliation->statementMatch->review?->decision === 'accepted'
                    && $reconciliation->positionSnapshot->review?->decision === 'accepted'
                    && $reconciliation->cashBalanceSnapshot->review?->decision === 'accepted', 422, 'Both new portfolio snapshots and the official statement match must be independently accepted before reconciliation can be accepted.');
            }

            $review = TradePostSettlementReconciliationReview::create([
                'uuid' => (string) Str::uuid(),
                'post_settlement_reconciliation_id' => $reconciliation->id,
                'decision' => $decision === 'accept' ? 'accepted' : 'quarantined',
                'note' => trim($note),
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.post_settlement.'.$review->decision, 'Independent post-settlement portfolio reconciliation review recorded.', null, [
                'reconciliation_uuid' => $reconciliation->uuid,
                'review_uuid' => $review->uuid,
                'decision' => $review->decision,
            ]);

            if ($review->decision === 'quarantined') {
                app(TradingOperationsExceptionService::class)->open('post_settlement_quarantined', 'high', 'trade_post_settlement_reconciliation_review', $review->uuid, 'Post-settlement portfolio reconciliation quarantined', $note, ['reconciliation_uuid' => $reconciliation->uuid], $actor, $order, $reconciliation->portfolio, $request);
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
