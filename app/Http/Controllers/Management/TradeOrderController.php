<?php

namespace App\Http\Controllers\Management;

use App\Models\MarketInstrument;
use App\Models\PortfolioCashAccount;
use App\Models\TradeOrderInstruction;
use App\Models\TraderMandateAssignment;
use App\Models\TraderProfile;
use App\Services\TradeOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TradeOrderController
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $management = $user->can('trading.orders.management.read');
        abort_unless($user->can('trading.access') || $management, 403);

        $profile = TraderProfile::query()->where('user_id', $user->id)->first();
        $assignments = $profile && $profile->status === 'approved'
            ? TraderMandateAssignment::query()
                ->with(['mandate:id,uuid,mandate_code,name,permitted_instruments', 'portfolio:id,uuid,portfolio_code,name,base_currency_code'])
                ->where('trader_profile_id', $profile->id)
                ->where('status', 'active')
                ->whereHas('portfolio', fn ($query) => $query->where('status', 'active'))
                ->whereHas('mandate', fn ($query) => $query->where('status', 'approved'))
                ->whereDate('effective_from', '<=', now()->toDateString())
                ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', now()->toDateString()))
                ->orderByDesc('effective_from')
                ->get()
            : collect();

        $ordersQuery = TradeOrderInstruction::query()->with([
            'traderProfile:id,uuid,trader_code,user_id',
            'traderProfile.user:id,name',
            'assignment:id,uuid,portfolio_id,trading_mandate_id',
            'portfolio:id,uuid,portfolio_code,name',
            'mandate:id,uuid,mandate_code,name',
            'instrument:id,uuid,symbol,name,asset_class,quote_currency_code',
            'creator:id,name',
            'reviewer:id,name',
            'canceller:id,name',
            'preTradeAssessments',
            'preTradeRiskAssessments',
            'executionFills.review',
            'executionFills.reporter:id,name',
            'executionFills.review.reviewer:id,name',
            'executionFills.settlement.review',
            'executionFills.settlement.reporter:id,name',
            'executionFills.settlement.review.reviewer:id,name',
            'executionFills.statementMatches.review',
            'executionFills.statementMatches.reporter:id,name',
            'executionFills.statementMatches.review.reviewer:id,name',
            'executionFills.statementMatches.postSettlementReconciliations.review',
            'executionFills.statementMatches.postSettlementReconciliations.positionSnapshot.review',
            'executionFills.statementMatches.postSettlementReconciliations.cashBalanceSnapshot.review',
            'executionFills.statementMatches.postSettlementReconciliations.reporter:id,name',
            'executionFills.statementMatches.postSettlementReconciliations.review.reviewer:id,name',
        ])->latest();

        $ownOrders = $profile
            ? (clone $ordersQuery)->where('trader_profile_id', $profile->id)->limit(100)->get()
            : collect();
        $managementOrders = $management
            ? (clone $ordersQuery)->limit(200)->get()
            : [];

        return Inertia::render('Portals/TradeOrders', [
            'profile' => $profile,
            'assignments' => $assignments,
            'instruments' => MarketInstrument::query()->where('is_active', true)->orderBy('symbol')->get([
                'id', 'uuid', 'symbol', 'name', 'asset_class', 'quote_currency_code',
            ]),
            'orders' => $ownOrders,
            'managementOrders' => $managementOrders,
            'cashAccounts' => $user->can('trading.post_settlement.record')
                ? PortfolioCashAccount::query()->with('portfolio:id,uuid,portfolio_code,name')->where('status', 'active')->get(['id', 'uuid', 'portfolio_id', 'currency_code', 'account_reference_masked'])
                : [],
            'permissions' => [
                'create' => $user->can('trading.orders.create'),
                'managementRead' => $management,
                'approve' => $user->can('trading.orders.approve'),
                'cancel' => $user->can('trading.orders.cancel'),
                'executionRead' => $user->can('trading.executions.read') || $management,
                'executionRecord' => $user->can('trading.executions.record'),
                'executionReview' => $user->can('trading.executions.review'),
                'settlementRead' => $user->can('trading.settlements.read') || $management,
                'settlementRecord' => $user->can('trading.settlements.record'),
                'settlementReview' => $user->can('trading.settlements.review'),
                'statementRead' => $user->can('trading.statements.read') || $management,
                'statementRecord' => $user->can('trading.statements.record'),
                'statementReview' => $user->can('trading.statements.review'),
                'postSettlementRead' => $user->can('trading.post_settlement.read'),
                'postSettlementRecord' => $user->can('trading.post_settlement.record'),
                'postSettlementReview' => $user->can('trading.post_settlement.review'),
            ],
        ]);
    }

    public function create(Request $request, TradeOrderService $service): RedirectResponse
    {
        $service->createOrder($request->all(), $request->user(), $request);

        return back()->with('success', 'Trade order instruction saved as a draft. It has not been transmitted.');
    }

    public function submit(Request $request, string $order, TradeOrderService $service): RedirectResponse
    {
        $service->submitOrder($order, $request->user(), $request);

        return back()->with('success', 'Trade order instruction submitted for independent review. No external order was transmitted.');
    }

    public function review(Request $request, string $order, TradeOrderService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['required', 'string', 'min:8', 'max:1000'],
            'review_checklist' => ['nullable', 'array'],
        ]);
        $service->reviewOrder($order, $data['decision'], $data['note'], $data['review_checklist'] ?? [], $request->user(), $request);

        return back()->with('success', 'Trade order instruction review recorded. No external order was transmitted.');
    }

    public function cancel(Request $request, string $order, TradeOrderService $service): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:8', 'max:1000']]);
        $service->cancelOrder($order, $data['reason'], $request->user(), $request);

        return back()->with('success', 'Trade order instruction cancelled.');
    }
}
