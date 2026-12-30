<?php

namespace App\Services;

use App\Models\CurrencyExchangeRate;
use App\Models\InvestmentPortfolio;
use App\Models\MarketDataObservation;
use App\Models\PortfolioPositionSnapshot;
use App\Models\PortfolioValuationLine;
use App\Models\PortfolioValuationRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PortfolioValuationService
{
    public function __construct(
        private readonly MarketDataFreshnessService $freshness,
    ) {}

    public function run(string $portfolioUuid, array $input, User $actor, Request $request): PortfolioValuationRun
    {
        abort_unless($actor->hasPermissionTo('portfolio.valuation.run') || $actor->hasRole('super-admin'), 403);
        abort_unless($actor->status === 'active', 403);

        $data = validator($input, [
            'valuation_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ])->validate();
        $valuationCutoff = CarbonImmutable::parse($data['valuation_date'])->endOfDay();

        return DB::transaction(function () use ($portfolioUuid, $data, $valuationCutoff, $actor, $request): PortfolioValuationRun {
            $portfolio = InvestmentPortfolio::query()->lockForUpdate()->where('uuid', $portfolioUuid)->firstOrFail();
            abort_unless($portfolio->status === 'active', 422, 'Only independently approved active portfolios can be valued.');

            $run = PortfolioValuationRun::create([
                'uuid' => (string) Str::uuid(),
                'portfolio_id' => $portfolio->id,
                'valuation_date' => $data['valuation_date'],
                'base_currency_code' => $portfolio->base_currency_code,
                'methodology_code' => 'accepted-last-price-direct-fx',
                'methodology_version' => '1.2.0',
                'status' => 'building',
                'created_by' => $actor->id,
            ]);

            $snapshots = PortfolioPositionSnapshot::query()
                ->where('portfolio_id', $portfolio->id)
                ->whereDate('as_of_date', '<=', $data['valuation_date'])
                ->with(['instrument', 'review'])
                ->orderByDesc('as_of_date')
                ->orderByDesc('received_at')
                ->get()
                ->groupBy('instrument_id');

            $positionCount = 0;
            $valuedCount = 0;

            foreach ($snapshots as $instrumentSnapshots) {
                $latestDate = $instrumentSnapshots->first()->as_of_date->toDateString();
                $latestSnapshots = $instrumentSnapshots->filter(
                    fn (PortfolioPositionSnapshot $snapshot): bool => $snapshot->as_of_date->toDateString() === $latestDate,
                );

                if ($latestSnapshots->count() > 1) {
                    foreach ($latestSnapshots as $snapshot) {
                        $this->recordException($run, $snapshot, 'conflicting_position_sources', 'More than one source snapshot exists for this instrument on the latest position date.');
                        $positionCount++;
                    }
                    continue;
                }

                $snapshot = $latestSnapshots->first();
                $positionCount++;
                $line = $this->valueSnapshot($run, $portfolio, $snapshot, $valuationCutoff);

                if ($line->status === 'valued') {
                    $valuedCount++;
                }
            }

            $exceptionCount = $positionCount - $valuedCount;
            $total = null;
            if ($positionCount > 0 && $exceptionCount === 0) {
                $aggregate = DB::selectOne(
                    'SELECT SUM(converted_market_value_amount) AS total FROM portfolio_valuation_lines WHERE valuation_run_id = ?',
                    [$run->id],
                );
                $total = (string) ($aggregate->total ?? '0');
            }

            $run->forceFill([
                'status' => $positionCount > 0 && $exceptionCount === 0 ? 'complete' : 'incomplete',
                'total_market_value' => $total,
                'position_count' => $positionCount,
                'valued_position_count' => $valuedCount,
                'exception_count' => $exceptionCount,
                'generated_at' => now(),
            ])->save();

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'portfolio.valuation.generated', 'Indicative portfolio valuation run generated.', null, [
                'portfolio_uuid' => $portfolio->uuid,
                'valuation_run_uuid' => $run->uuid,
                'valuation_date' => $run->valuation_date->toDateString(),
                'status' => $run->status,
                'position_count' => $positionCount,
                'valued_position_count' => $valuedCount,
                'exception_count' => $exceptionCount,
                'base_currency_code' => $run->base_currency_code,
                'methodology_version' => $run->methodology_version,
            ]);

            return $run;
        });
    }

    private function valueSnapshot(
        PortfolioValuationRun $run,
        InvestmentPortfolio $portfolio,
        PortfolioPositionSnapshot $snapshot,
        CarbonImmutable $valuationCutoff,
    ): PortfolioValuationLine {
        if ($snapshot->review?->decision !== 'accepted' || $snapshot->review->reviewed_at->gt($valuationCutoff)) {
            $status = $snapshot->review?->decision === 'quarantined' ? 'quarantined_position' : 'unreviewed_position';

            return $this->recordException($run, $snapshot, $status, 'The latest position snapshot was not independently accepted by the valuation cut-off.');
        }

        $maxAgeDays = max(0, (int) config('portfolio.valuation.position_max_age_days', 1));
        if ($snapshot->as_of_date->lt($valuationCutoff->startOfDay()->subDays($maxAgeDays))) {
            return $this->recordException($run, $snapshot, 'stale_position', 'The latest accepted position snapshot is outside the configured age window at the valuation cut-off.');
        }

        $observation = MarketDataObservation::query()
            ->with(['review', 'instrument'])
            ->where('instrument_id', $snapshot->instrument_id)
            ->where('observed_at', '<=', $valuationCutoff)
            ->latest('observed_at')
            ->first();

        if (! $observation) {
            return $this->recordException($run, $snapshot, 'missing_price', 'No market observation is available on or before the valuation cut-off.');
        }

        if ($observation->review?->decision !== 'accepted' || $observation->review->reviewed_at->gt($valuationCutoff)) {
            $status = $observation->review?->decision === 'quarantined' ? 'quarantined_price' : 'unreviewed_price';

            return $this->recordException($run, $snapshot, $status, 'The latest market observation was not independently accepted by the valuation cut-off.');
        }

        if ($this->freshness->classifyAt($observation, $valuationCutoff)['status'] !== 'fresh') {
            return $this->recordException($run, $snapshot, 'stale_price', 'The latest accepted market observation is outside its configured freshness window at the valuation cut-off.');
        }

        if ($observation->last_price === null) {
            return $this->recordException($run, $snapshot, 'missing_price', 'The accepted market observation does not contain a last-traded price.');
        }

        $marketValue = (string) DB::selectOne(
            'SELECT CAST(? AS NUMERIC) * CAST(? AS NUMERIC) AS amount',
            [$snapshot->quantity, $observation->last_price],
        )->amount;

        $conversion = $this->convertToPortfolioCurrency(
            $marketValue,
            $observation->quote_currency_code,
            $portfolio->base_currency_code,
            $valuationCutoff,
        );

        if (! $conversion['success']) {
            return $this->recordException($run, $snapshot, $conversion['status'], $conversion['reason']);
        }

        return PortfolioValuationLine::create([
            'uuid' => (string) Str::uuid(),
            'valuation_run_id' => $run->id,
            'position_snapshot_id' => $snapshot->id,
            'instrument_id' => $snapshot->instrument_id,
            'market_observation_id' => $observation->id,
            'quantity' => $snapshot->quantity,
            'unit_price' => $observation->last_price,
            'quote_currency_code' => $observation->quote_currency_code,
            'market_value_amount' => $marketValue,
            'fx_rate_id' => $conversion['fx_rate_id'],
            'fx_rate' => $conversion['fx_rate'],
            'fx_effective_at' => $conversion['fx_effective_at'],
            'converted_market_value_amount' => $conversion['converted_amount'],
            'status' => 'valued',
        ]);
    }

    /**
     * Convert using one directly verified currency-pair observation.
     * The stored convention is one base-currency unit = rate quote-currency units.
     *
     * @return array{success: bool, status: ?string, reason: ?string, converted_amount: ?string, fx_rate_id: ?int, fx_rate: ?string, fx_effective_at: mixed}
     */
    private function convertToPortfolioCurrency(
        string $amount,
        string $sourceCurrency,
        string $targetCurrency,
        CarbonImmutable $valuationCutoff,
    ): array {
        if ($sourceCurrency === $targetCurrency) {
            return [
                'success' => true,
                'status' => null,
                'reason' => null,
                'converted_amount' => $amount,
                'fx_rate_id' => null,
                'fx_rate' => null,
                'fx_effective_at' => null,
            ];
        }

        $rates = CurrencyExchangeRate::query()
            ->where(function ($query) use ($sourceCurrency, $targetCurrency): void {
                $query->where(function ($pair) use ($sourceCurrency, $targetCurrency): void {
                    $pair->where('base_currency_code', $targetCurrency)->where('quote_currency_code', $sourceCurrency);
                })->orWhere(function ($pair) use ($sourceCurrency, $targetCurrency): void {
                    $pair->where('base_currency_code', $sourceCurrency)->where('quote_currency_code', $targetCurrency);
                });
            })
            ->where('effective_at', '<=', $valuationCutoff)
            ->orderByDesc('effective_at')
            ->orderByDesc('created_at')
            ->get();

        if ($rates->isEmpty()) {
            return $this->fxException('missing_fx_rate', 'No directly matching FX reference rate exists for this currency pair by the valuation cut-off.');
        }

        $latestEffectiveAt = $rates->first()->effective_at;
        $latestRates = $rates->filter(fn (CurrencyExchangeRate $rate): bool => $rate->effective_at->equalTo($latestEffectiveAt));
        if ($latestRates->count() !== 1) {
            return $this->fxException('ambiguous_fx_rate', 'Multiple FX reference rates share the latest effective timestamp for this pair.');
        }

        $rate = $latestRates->first();
        if ($rate->status !== 'verified' || $rate->reviewed_at === null || $rate->reviewed_at->gt($valuationCutoff)) {
            $status = $rate->status === 'rejected' ? 'rejected_fx_rate' : 'unverified_fx_rate';

            return $this->fxException($status, 'The latest FX reference rate was not independently verified by the valuation cut-off.');
        }

        $maxAgeHours = max(1, (int) config('portfolio.valuation.fx_max_age_hours', 24));
        if ($rate->effective_at->lt($valuationCutoff->subHours($maxAgeHours))) {
            return $this->fxException('stale_fx_rate', 'The latest verified FX reference rate is outside the configured age window at the valuation cut-off.');
        }

        if ($rate->base_currency_code === $targetCurrency && $rate->quote_currency_code === $sourceCurrency) {
            $converted = DB::selectOne(
                'SELECT CAST(? AS NUMERIC) / CAST(? AS NUMERIC) AS amount',
                [$amount, $rate->rate],
            )->amount;
        } else {
            $converted = DB::selectOne(
                'SELECT CAST(? AS NUMERIC) * CAST(? AS NUMERIC) AS amount',
                [$amount, $rate->rate],
            )->amount;
        }

        return [
            'success' => true,
            'status' => null,
            'reason' => null,
            'converted_amount' => (string) $converted,
            'fx_rate_id' => $rate->id,
            'fx_rate' => (string) $rate->rate,
            'fx_effective_at' => $rate->effective_at,
        ];
    }

    private function fxException(string $status, string $reason): array
    {
        return [
            'success' => false,
            'status' => $status,
            'reason' => $reason,
            'converted_amount' => null,
            'fx_rate_id' => null,
            'fx_rate' => null,
            'fx_effective_at' => null,
        ];
    }

    private function recordException(
        PortfolioValuationRun $run,
        PortfolioPositionSnapshot $snapshot,
        string $status,
        string $reason,
    ): PortfolioValuationLine {
        return PortfolioValuationLine::create([
            'uuid' => (string) Str::uuid(),
            'valuation_run_id' => $run->id,
            'position_snapshot_id' => $snapshot->id,
            'instrument_id' => $snapshot->instrument_id,
            'quantity' => $snapshot->quantity,
            'status' => $status,
            'reason' => $reason,
        ]);
    }
}
