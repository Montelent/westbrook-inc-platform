<?php

namespace App\Http\Controllers\Management;

use App\Models\TradeExecutionFillReport;
use App\Models\TradeExecutionSettlementReport;
use App\Models\TradeExecutionStatementMatch;
use App\Models\TradeOrderInstruction;
use App\Models\TradePostSettlementReconciliation;
use App\Models\TradingOperationsException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TradingOperationsDashboardController
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('trading.orders.management.read'), 403);

        return Inertia::render('Trading/OperationsDashboard', [
            'metrics' => [
                'orders_in_review' => TradeOrderInstruction::query()->where('status', 'in_review')->count(),
                'approved_orders' => TradeOrderInstruction::query()->where('status', 'approved')->count(),
                'pending_fill_reviews' => TradeExecutionFillReport::query()->whereDoesntHave('review')->count(),
                'quarantined_fills' => TradeExecutionFillReport::query()->whereHas('review', fn ($query) => $query->where('decision', 'quarantined'))->count(),
                'failed_settlements' => TradeExecutionSettlementReport::query()->where('status', 'failed')->count(),
                'pending_settlement_reviews' => TradeExecutionSettlementReport::query()->whereDoesntHave('review')->count(),
                'statement_mismatches' => TradeExecutionStatementMatch::query()->where('match_status', 'mismatch')->count(),
                'pending_statement_reviews' => TradeExecutionStatementMatch::query()->whereDoesntHave('review')->count(),
                'pending_post_settlement_reconciliations' => TradePostSettlementReconciliation::query()->whereDoesntHave('review')->count(),
                'open_exceptions' => TradingOperationsException::query()->whereIn('status', ['open', 'in_review'])->count(),
                'critical_exceptions' => TradingOperationsException::query()->where('severity', 'critical')->whereIn('status', ['open', 'in_review'])->count(),
            ],
            'recentExceptions' => TradingOperationsException::query()
                ->with(['order:id,uuid,order_reference', 'portfolio:id,portfolio_code', 'assignee:id,name'])
                ->whereIn('status', ['open', 'in_review'])
                ->latest()
                ->limit(10)
                ->get(),
            'recentSettlements' => TradeExecutionSettlementReport::query()
                ->with(['fill.order:id,uuid,order_reference', 'review'])
                ->latest()
                ->limit(10)
                ->get(),
            'recentStatementMismatches' => TradeExecutionStatementMatch::query()
                ->with(['fill.order:id,uuid,order_reference', 'review'])
                ->where('match_status', 'mismatch')
                ->latest()
                ->limit(10)
                ->get(),
        ]);
    }
}
