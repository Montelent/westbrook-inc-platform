<?php

namespace App\Services;

use App\Models\CurrencyExchangeRate;
use App\Models\InvestmentPortfolio;
use App\Models\MarketDataObservation;
use App\Models\PortfolioValuationRun;
use App\Models\TradeOrderInstruction;
use App\Models\TradeOrderPreTradeRiskAssessment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TradeOrderPreTradeRiskCheckService
{
    public function __construct(
        private readonly PortfolioRiskLimitAssessmentService $riskLimits,
    ) {}

    public function assess(TradeOrderInstruction $order, User $actor, Request $request): TradeOrderPreTradeRiskAssessment
    {
        $portfolio = InvestmentPortfolio::query()->lockForUpdate()->findOrFail($order->portfolio_id);
        $instrument = $order->instrument()->lockForUpdate()->firstOrFail();
        $now = now();
        $run = PortfolioValuationRun::query()
            ->where('portfolio_id', $portfolio->id)
            ->where('status', 'complete')
            ->whereHas('review', fn ($query) => $query->where('decision', 'accepted'))
            ->with('review')
            ->orderByDesc('valuation_date')
            ->orderByDesc('generated_at')
            ->lockForUpdate()
            ->first();

        $decision = 'blocked';
        $reason = 'missing_accepted_valuation';
        $summary = 'A recent complete and independently accepted portfolio valuation is required for pre-trade concentration checks.';
        $price = null;
        $orderNotional = null;
        $convertedNotional = null;
        $projectedTotal = null;
        $projectedMaxWeight = null;
        $projectedHhi = null;
        $riskResults = [];
        $evidence = [
            'portfolio_uuid' => $portfolio->uuid,
            'instrument_uuid' => $instrument->uuid,
            'order_reference' => $order->order_reference,
            'market_observation_uuid' => null,
            'fx_rate_uuid' => null,
            'valuation_run_uuid' => $run?->uuid,
        ];

        if ($run && $run->review?->reviewed_at && $run->review->reviewed_at->lte($now)) {
            $maxAgeDays = max(0, (int) config('portfolio.pre_trade.valuation_max_age_days', 1));
            if ($run->valuation_date->lt($now->copy()->startOfDay()->subDays($maxAgeDays))) {
                [$reason, $summary] = ['stale_accepted_valuation', 'The latest accepted complete valuation is outside the configured freshness window.'];
            } elseif (\App\Models\PortfolioPositionSnapshot::query()
                ->where('portfolio_id', $portfolio->id)
                ->whereDate('as_of_date', '>', $run->valuation_date)
                ->exists()) {
                [$reason, $summary] = ['valuation_behind_position_data', 'A portfolio position snapshot is newer than the accepted valuation; generate and accept a refreshed valuation before approving an order.'];
            } else {
                $price = $order->order_type === 'limit'
                    ? (string) $order->limit_price
                    : $this->acceptedFreshPrice($order, $now, $evidence);

                if ($price === null) {
                    [$reason, $summary] = ['missing_accepted_order_price', 'A recent independently accepted market price is required to project the order impact.'];
                } else {
                    $orderNotional = (string) DB::selectOne(
                        'SELECT CAST(? AS NUMERIC) * CAST(? AS NUMERIC) AS amount',
                        [(string) $order->quantity, $price],
                    )->amount;
                    $conversion = $this->convertToBaseCurrency($orderNotional, $order->currency_code, $portfolio->base_currency_code, $now);
                    if (! $conversion['success']) {
                        [$reason, $summary] = [$conversion['reason_code'], $conversion['summary']];
                    } else {
                        $convertedNotional = $conversion['amount'];
                        $evidence['fx_rate_uuid'] = $conversion['rate_uuid'];

                        $currentInstrument = DB::table('portfolio_valuation_lines')
                            ->where('valuation_run_id', $run->id)
                            ->where('instrument_id', $instrument->id)
                            ->where('status', 'valued')
                            ->selectRaw('SUM(converted_market_value_amount) AS amount')
                            ->first();
                        $currentInstrumentAmount = (string) ($currentInstrument->amount ?? '0');
                        $currentTotal = (string) $run->total_market_value;

                        $notionalWithinCurrentPosition = $order->side !== 'sell' || (bool) DB::selectOne(
                            'SELECT CASE WHEN CAST(? AS NUMERIC) <= CAST(? AS NUMERIC) THEN 1 ELSE 0 END AS within_position',
                            [$convertedNotional, $currentInstrumentAmount],
                        )->within_position;

                        if (! $notionalWithinCurrentPosition) {
                            [$reason, $summary] = ['sell_exceeds_valued_position', 'The projected sale notional exceeds the instrument value in the latest accepted valuation; reconcile position and valuation records.'];
                        } else {
                            $projectedTotal = (string) DB::selectOne(
                                $order->side === 'buy'
                                    ? 'SELECT CAST(? AS NUMERIC) + CAST(? AS NUMERIC) AS amount'
                                    : 'SELECT CAST(? AS NUMERIC) - CAST(? AS NUMERIC) AS amount',
                                [$currentTotal, $convertedNotional],
                            )->amount;

                            $positiveTotal = (bool) DB::selectOne(
                                'SELECT CASE WHEN CAST(? AS NUMERIC) > 0 THEN 1 ELSE 0 END AS positive',
                                [$projectedTotal],
                            )->positive;

                            if (! $positiveTotal) {
                                [$reason, $summary] = ['non_positive_projected_portfolio_value', 'The projected portfolio value is not positive; concentration cannot be assessed safely.'];
                            } else {
                                $impact = DB::selectOne(
                                    <<<'SQL'
WITH current_exposure AS (
    SELECT instrument_id, SUM(converted_market_value_amount) AS amount
    FROM portfolio_valuation_lines
    WHERE valuation_run_id = ? AND status = 'valued'
    GROUP BY instrument_id
),
adjusted_exposure AS (
    SELECT instrument_id,
        CASE WHEN instrument_id = ? THEN
            CASE WHEN ? = 'buy'
                THEN amount + CAST(? AS NUMERIC)
                ELSE GREATEST(amount - CAST(? AS NUMERIC), 0)
            END
        ELSE amount END AS amount
    FROM current_exposure
    UNION ALL
    SELECT ?, CASE WHEN ? = 'buy' THEN CAST(? AS NUMERIC) ELSE 0::numeric END
    WHERE NOT EXISTS (SELECT 1 FROM current_exposure WHERE instrument_id = ?)
)
SELECT
    MAX((amount / CAST(? AS NUMERIC)) * 100) AS max_weight,
    SUM(POWER((amount / CAST(? AS NUMERIC)) * 100, 2)) AS hhi
FROM adjusted_exposure
SQL,
                                    [
                                        $run->id,
                                        $instrument->id,
                                        $order->side,
                                        $convertedNotional,
                                        $convertedNotional,
                                        $instrument->id,
                                        $order->side,
                                        $convertedNotional,
                                        $instrument->id,
                                        $projectedTotal,
                                        $projectedTotal,
                                    ],
                                );

                                $projectedMaxWeight = (string) ($impact->max_weight ?? '0');
                                $projectedHhi = (string) ($impact->hhi ?? '0');
                                $riskResults = $this->riskLimits->assess($portfolio, [
                                    'valuation_date' => $now->toDateString(),
                                    'max_single_instrument_weight' => $projectedMaxWeight,
                                    'instrument_hhi' => $projectedHhi,
                                ]);
                                $failed = collect($riskResults)->first(fn (array $result): bool => $result['status'] !== 'within_limit');

                                if ($failed) {
                                    [$reason, $summary] = ['risk_limit_'.$failed['status'], $failed['label'].': '.$failed['reason']];
                                } else {
                                    [$decision, $reason, $summary] = ['passed', 'within_approved_limits', 'Projected post-order single-instrument weight and instrument HHI are within the currently effective approved portfolio limits.'];
                                }
                            }
                        }
                    }
                }
            }
        }

        $assessment = TradeOrderPreTradeRiskAssessment::create([
            'uuid' => (string) Str::uuid(),
            'trade_order_instruction_id' => $order->id,
            'decision' => $decision,
            'reason_code' => $reason,
            'summary' => $summary,
            'valuation_run_id' => $run?->id,
            'reference_price' => $price,
            'quote_currency_code' => $order->currency_code,
            'order_notional_amount' => $orderNotional,
            'converted_order_notional_amount' => $convertedNotional,
            'base_currency_code' => $portfolio->base_currency_code,
            'projected_total_market_value' => $projectedTotal,
            'projected_max_single_instrument_weight' => $projectedMaxWeight,
            'projected_instrument_hhi' => $projectedHhi,
            'risk_limit_results' => $riskResults,
            'source_evidence' => $evidence,
            'assessed_by' => $actor->id,
            'assessed_at' => $now,
        ]);

        app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.order.pre_trade_risk_'.$decision, 'Pre-trade concentration and approved risk-limit assessment recorded.', null, [
            'order_uuid' => $order->uuid,
            'assessment_uuid' => $assessment->uuid,
            'decision' => $decision,
            'reason_code' => $reason,
            'valuation_run_uuid' => $run?->uuid,
        ]);

        if ($decision === 'blocked') {
            app(TradingOperationsExceptionService::class)->open('pre_trade_risk_block', 'high', 'trade_order_pre_trade_risk_assessment', $assessment->uuid, 'Pre-trade risk-limit check blocked', $summary, ['reason_code' => $reason, 'order_reference' => $order->order_reference], $actor, $order, $portfolio, $request);
        }

        return $assessment;
    }

    private function acceptedFreshPrice(TradeOrderInstruction $order, $now, array &$evidence): ?string
    {
        $observation = MarketDataObservation::query()
            ->with('review')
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

        $evidence['market_observation_uuid'] = $observation->uuid;

        return (string) $observation->last_price;
    }

    /**
     * Use one directly verified pair only; no synthetic/cross-rate paths are inferred.
     *
     * @return array{success: bool, reason_code: ?string, summary: ?string, amount: ?string, rate_uuid: ?string}
     */
    private function convertToBaseCurrency(string $amount, string $source, string $target, $now): array
    {
        if ($source === $target) {
            return ['success' => true, 'reason_code' => null, 'summary' => null, 'amount' => $amount, 'rate_uuid' => null];
        }

        $rates = CurrencyExchangeRate::query()
            ->where(function ($query) use ($source, $target): void {
                $query->where(fn ($pair) => $pair->where('base_currency_code', $target)->where('quote_currency_code', $source))
                    ->orWhere(fn ($pair) => $pair->where('base_currency_code', $source)->where('quote_currency_code', $target));
            })
            ->where('effective_at', '<=', $now)
            ->orderByDesc('effective_at')
            ->orderByDesc('created_at')
            ->get();

        if ($rates->isEmpty()) {
            return ['success' => false, 'reason_code' => 'missing_verified_fx', 'summary' => 'No directly matching verified FX reference rate is available.', 'amount' => null, 'rate_uuid' => null];
        }

        $latestAt = $rates->first()->effective_at;
        $latest = $rates->filter(fn (CurrencyExchangeRate $rate): bool => $rate->effective_at->equalTo($latestAt));
        if ($latest->count() !== 1) {
            return ['success' => false, 'reason_code' => 'ambiguous_verified_fx', 'summary' => 'Multiple FX rates share the latest effective timestamp.', 'amount' => null, 'rate_uuid' => null];
        }

        $rate = $latest->first();
        if ($rate->status !== 'verified' || ! $rate->reviewed_at || $rate->reviewed_at->gt($now)) {
            return ['success' => false, 'reason_code' => 'unverified_fx', 'summary' => 'The latest directly matching FX rate is not independently verified.', 'amount' => null, 'rate_uuid' => $rate->uuid];
        }

        $maxAgeHours = max(1, (int) config('portfolio.pre_trade.fx_max_age_hours', 24));
        if ($rate->effective_at->lt($now->copy()->subHours($maxAgeHours))) {
            return ['success' => false, 'reason_code' => 'stale_verified_fx', 'summary' => 'The latest verified FX rate is outside the configured freshness window.', 'amount' => null, 'rate_uuid' => $rate->uuid];
        }

        $converted = $rate->base_currency_code === $target
            ? DB::selectOne('SELECT CAST(? AS NUMERIC) / CAST(? AS NUMERIC) AS amount', [$amount, (string) $rate->rate])->amount
            : DB::selectOne('SELECT CAST(? AS NUMERIC) * CAST(? AS NUMERIC) AS amount', [$amount, (string) $rate->rate])->amount;

        return ['success' => true, 'reason_code' => null, 'summary' => null, 'amount' => (string) $converted, 'rate_uuid' => $rate->uuid];
    }
}
