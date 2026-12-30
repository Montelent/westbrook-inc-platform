<?php

namespace App\Services;

use App\Models\MarketDataObservation;
use App\Models\PortfolioCashAccount;
use App\Models\PortfolioCashBalanceSnapshot;
use App\Models\PortfolioPositionSnapshot;
use App\Models\TradeOrderInstruction;
use App\Models\TradeOrderPreTradeAssessment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TradeOrderPreTradeCheckService
{
    public function assess(TradeOrderInstruction $order, User $actor, Request $request): TradeOrderPreTradeAssessment
    {
        $portfolio = $order->portfolio()->lockForUpdate()->firstOrFail();
        $instrument = $order->instrument()->lockForUpdate()->firstOrFail();
        $now = now();
        $evidence = [
            'portfolio_uuid' => $portfolio->uuid,
            'instrument_uuid' => $instrument->uuid,
            'order_reference' => $order->order_reference,
            'cash_snapshot_uuids' => [],
            'outstanding_buy_order_references' => [],
            'outstanding_buy_assessments' => [],
            'outstanding_sell_order_references' => [],
            'market_observations' => [],
        ];
        $price = null;
        $estimatedAmount = null;
        $availableAmount = null;
        $availableQuantity = null;
        $reason = 'passed';
        $summary = 'Cash or accepted holdings are sufficient for this instruction based on the latest accepted records.';

        if ($order->side === 'buy') {
            $price = $order->order_type === 'limit'
                ? (string) $order->limit_price
                : $this->acceptedFreshPrice($order, $now, $evidence);

            if ($price === null) {
                [$reason, $summary] = ['missing_accepted_price', 'A current accepted market price is required to estimate this market buy instruction.'];
            } else {
                $estimatedAmount = (string) DB::selectOne(
                    'SELECT CAST(? AS NUMERIC) * CAST(? AS NUMERIC) AS amount',
                    [(string) $order->quantity, $price],
                )->amount;

                $cashAccounts = PortfolioCashAccount::query()
                    ->where('portfolio_id', $portfolio->id)
                    ->where('currency_code', $order->currency_code)
                    ->where('status', 'active')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($cashAccounts->isEmpty()) {
                    [$reason, $summary] = ['missing_cash_account', 'No active portfolio cash account exists in the order currency.'];
                } else {
                    $availableAmount = '0';
                    $maxAgeMinutes = max(1, (int) config('portfolio.pre_trade.cash_max_age_minutes', 1440));
                    foreach ($cashAccounts as $account) {
                        $snapshot = PortfolioCashBalanceSnapshot::query()
                            ->with('review')
                            ->where('cash_account_id', $account->id)
                            ->orderByDesc('as_of_at')
                            ->orderByDesc('received_at')
                            ->lockForUpdate()
                            ->first();

                        if (! $snapshot || $snapshot->review?->decision !== 'accepted' || $snapshot->review->reviewed_at->gt($now)) {
                            [$reason, $summary] = ['cash_snapshot_not_accepted', 'Every active cash account in the order currency must have a latest independently accepted balance snapshot.'];
                            break;
                        }

                        if ($snapshot->as_of_at->gt($now) || $snapshot->as_of_at->lt($now->copy()->subMinutes($maxAgeMinutes))) {
                            [$reason, $summary] = ['cash_snapshot_stale', 'A latest accepted cash balance snapshot is missing or outside the configured freshness window.'];
                            break;
                        }

                        $availableAmount = (string) DB::selectOne(
                            'SELECT CAST(? AS NUMERIC) + CAST(? AS NUMERIC) AS amount',
                            [$availableAmount, (string) $snapshot->available_balance],
                        )->amount;
                        $evidence['cash_snapshot_uuids'][] = $snapshot->uuid;
                    }
                }

                if ($reason === 'passed') {
                    $reserved = '0';
                    $openBuys = TradeOrderInstruction::query()
                        ->where('portfolio_id', $portfolio->id)
                        ->where('currency_code', $order->currency_code)
                        ->where('side', 'buy')
                        ->where('status', 'approved')
                        ->where('id', '<>', $order->id)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();

                    foreach ($openBuys as $openOrder) {
                        if ($openOrder->order_type === 'limit') {
                            $commitment = (string) DB::selectOne(
                                'SELECT CAST(? AS NUMERIC) * CAST(? AS NUMERIC) AS amount',
                                [(string) $openOrder->quantity, (string) $openOrder->limit_price],
                            )->amount;
                        } else {
                            $priorAssessment = TradeOrderPreTradeAssessment::query()
                                ->where('trade_order_instruction_id', $openOrder->id)
                                ->where('decision', 'passed')
                                ->latest('assessed_at')
                                ->first();
                            if (! $priorAssessment || $priorAssessment->estimated_order_amount === null) {
                                [$reason, $summary] = ['unassessed_approved_buy', 'An existing approved market-buy instruction has no recorded pre-trade amount; cancel or reconcile it before approving another buy.'];
                                break;
                            }
                            $commitment = (string) $priorAssessment->estimated_order_amount;
                            $evidence['outstanding_buy_assessments'][$openOrder->order_reference] = $priorAssessment->uuid;
                        }

                        $reserved = (string) DB::selectOne(
                            'SELECT CAST(? AS NUMERIC) + CAST(? AS NUMERIC) AS amount',
                            [$reserved, $commitment],
                        )->amount;
                        $evidence['outstanding_buy_order_references'][] = $openOrder->order_reference;
                    }

                    if ($reason === 'passed') {
                        $availableAmount = (string) DB::selectOne(
                            'SELECT GREATEST(CAST(? AS NUMERIC) - CAST(? AS NUMERIC), 0) AS amount',
                            [$availableAmount, $reserved],
                        )->amount;
                        $enough = DB::selectOne(
                            'SELECT CASE WHEN CAST(? AS NUMERIC) >= CAST(? AS NUMERIC) THEN 1 ELSE 0 END AS enough',
                            [$availableAmount, $estimatedAmount],
                        )->enough;
                        if (! $enough) {
                            [$reason, $summary] = ['insufficient_available_cash', 'Accepted available cash, after existing approved buy commitments, is insufficient for this order estimate.'];
                        }
                    }
                }
            }
        } else {
            $snapshots = PortfolioPositionSnapshot::query()
                ->with('review')
                ->where('portfolio_id', $portfolio->id)
                ->where('instrument_id', $instrument->id)
                ->orderByDesc('as_of_date')
                ->orderByDesc('received_at')
                ->lockForUpdate()
                ->get();

            if ($snapshots->isEmpty()) {
                [$reason, $summary] = ['missing_position_snapshot', 'No portfolio position snapshot exists for this instrument.'];
            } else {
                $latestDate = $snapshots->first()->as_of_date->toDateString();
                $latest = $snapshots->filter(fn (PortfolioPositionSnapshot $snapshot): bool => $snapshot->as_of_date->toDateString() === $latestDate);
                $snapshot = $latest->first();

                if ($latest->count() !== 1) {
                    [$reason, $summary] = ['conflicting_position_snapshots', 'Multiple source position snapshots exist for the latest date; reconcile them before approving a sell.'];
                } elseif ($snapshot->review?->decision !== 'accepted' || $snapshot->review->reviewed_at->gt($now)) {
                    [$reason, $summary] = ['position_not_accepted', 'The latest position snapshot has not been independently accepted.'];
                } else {
                    $maxAgeDays = max(0, (int) config('portfolio.pre_trade.position_max_age_days', 1));
                    if ($snapshot->as_of_date->lt($now->copy()->startOfDay()->subDays($maxAgeDays))) {
                        [$reason, $summary] = ['position_snapshot_stale', 'The latest accepted position snapshot is outside the configured freshness window.'];
                    } else {
                        $availableQuantity = (string) $snapshot->quantity;
                        $evidence['position_snapshot_uuid'] = $snapshot->uuid;
                        $reserved = '0';
                        $openSells = TradeOrderInstruction::query()
                            ->where('portfolio_id', $portfolio->id)
                            ->where('instrument_id', $instrument->id)
                            ->where('side', 'sell')
                            ->where('status', 'approved')
                            ->where('id', '<>', $order->id)
                            ->orderBy('id')
                            ->lockForUpdate()
                            ->get();

                        foreach ($openSells as $openOrder) {
                            $reserved = (string) DB::selectOne(
                                'SELECT CAST(? AS NUMERIC) + CAST(? AS NUMERIC) AS amount',
                                [$reserved, (string) $openOrder->quantity],
                            )->amount;
                            $evidence['outstanding_sell_order_references'][] = $openOrder->order_reference;
                        }

                        $availableQuantity = (string) DB::selectOne(
                            'SELECT GREATEST(CAST(? AS NUMERIC) - CAST(? AS NUMERIC), 0) AS amount',
                            [$availableQuantity, $reserved],
                        )->amount;
                        $enough = DB::selectOne(
                            'SELECT CASE WHEN CAST(? AS NUMERIC) >= CAST(? AS NUMERIC) THEN 1 ELSE 0 END AS enough',
                            [$availableQuantity, (string) $order->quantity],
                        )->enough;
                        if (! $enough) {
                            [$reason, $summary] = ['insufficient_available_holdings', 'Accepted position quantity, after existing approved sell commitments, is insufficient for this order.'];
                        }
                    }
                }
            }
        }

        $decision = $reason === 'passed' ? 'passed' : 'blocked';
        $assessment = TradeOrderPreTradeAssessment::create([
            'uuid' => (string) Str::uuid(),
            'trade_order_instruction_id' => $order->id,
            'decision' => $decision,
            'reason_code' => $reason,
            'summary' => $summary,
            'requested_quantity' => $order->quantity,
            'reference_price' => $price,
            'estimated_order_amount' => $estimatedAmount,
            'verified_available_amount' => $availableAmount,
            'verified_available_quantity' => $availableQuantity,
            'currency_code' => $order->currency_code,
            'source_evidence' => $evidence,
            'assessed_by' => $actor->id,
            'assessed_at' => $now,
        ]);

        app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.order.pre_trade_'.$decision, 'Pre-trade cash and holdings assessment recorded.', null, [
            'order_uuid' => $order->uuid,
            'assessment_uuid' => $assessment->uuid,
            'decision' => $decision,
            'reason_code' => $reason,
            'currency_code' => $order->currency_code,
        ]);

        if ($decision === 'blocked') {
            app(TradingOperationsExceptionService::class)->open('pre_trade_cash_holdings_block', 'high', 'trade_order_pre_trade_assessment', $assessment->uuid, 'Pre-trade cash or holdings check blocked', $summary, ['reason_code' => $reason, 'order_reference' => $order->order_reference], $actor, $order, $portfolio, $request);
        }

        return $assessment;
    }

    private function acceptedFreshPrice(TradeOrderInstruction $order, $now, array &$evidence): ?string
    {
        $observation = MarketDataObservation::query()
            ->with(['review', 'instrument'])
            ->where('instrument_id', $order->instrument_id)
            ->where('observed_at', '<=', $now)
            ->orderByDesc('observed_at')
            ->first();

        if (! $observation || $observation->review?->decision !== 'accepted' || $observation->review->reviewed_at->gt($now)) {
            return null;
        }

        $maxAgeMinutes = max(1, (int) config('portfolio.pre_trade.market_data_max_age_minutes', 60));
        if ($observation->observed_at->lt($now->copy()->subMinutes($maxAgeMinutes)) || $observation->quote_currency_code !== $order->currency_code || $observation->last_price === null) {
            return null;
        }

        $evidence['market_observations'][$order->order_reference] = $observation->uuid;

        return (string) $observation->last_price;
    }
}
