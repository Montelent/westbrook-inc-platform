<?php

namespace App\Services;

use App\Models\InvestmentPortfolio;
use App\Models\MarketDataObservation;
use App\Models\PortfolioPositionSnapshot;
use App\Models\PortfolioValuationLine;
use App\Models\PortfolioValuationRun;
use App\Models\User;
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
            'valuation_date' => ['required', 'date_format:Y-m-d', 'date_equals:today'],
        ])->validate();

        return DB::transaction(function () use ($portfolioUuid, $data, $actor, $request): PortfolioValuationRun {
            $portfolio = InvestmentPortfolio::query()->lockForUpdate()->where('uuid', $portfolioUuid)->firstOrFail();
            abort_unless($portfolio->status === 'active', 422, 'Only independently approved active portfolios can be valued.');

            $run = PortfolioValuationRun::create([
                'uuid' => (string) Str::uuid(),
                'portfolio_id' => $portfolio->id,
                'valuation_date' => $data['valuation_date'],
                'base_currency_code' => $portfolio->base_currency_code,
                'methodology_code' => 'accepted-last-price',
                'methodology_version' => '1.0.0',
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
                $line = $this->valueSnapshot($run, $portfolio, $snapshot, $data['valuation_date']);

                if ($line->status === 'valued') {
                    $valuedCount++;
                }
            }

            $exceptionCount = $positionCount - $valuedCount;
            $total = null;
            if ($positionCount > 0 && $exceptionCount === 0) {
                $aggregate = DB::selectOne(
                    'SELECT SUM(market_value_amount) AS total FROM portfolio_valuation_lines WHERE valuation_run_id = ?',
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
            ]);

            return $run;
        });
    }

    private function valueSnapshot(
        PortfolioValuationRun $run,
        InvestmentPortfolio $portfolio,
        PortfolioPositionSnapshot $snapshot,
        string $valuationDate,
    ): PortfolioValuationLine {
        if ($snapshot->review?->decision !== 'accepted') {
            $status = $snapshot->review?->decision === 'quarantined' ? 'quarantined_position' : 'unreviewed_position';

            return $this->recordException($run, $snapshot, $status, 'The latest position snapshot has not been independently accepted.');
        }

        $maxAgeDays = max(0, (int) config('portfolio.valuation.position_max_age_days', 1));
        if ($snapshot->as_of_date->lt(now()->startOfDay()->subDays($maxAgeDays))) {
            return $this->recordException($run, $snapshot, 'stale_position', 'The latest accepted position snapshot is outside the configured age window.');
        }

        $observation = MarketDataObservation::query()
            ->with(['review', 'instrument'])
            ->where('instrument_id', $snapshot->instrument_id)
            ->where('observed_at', '<=', now()->endOfDay())
            ->latest('observed_at')
            ->first();

        if (! $observation) {
            return $this->recordException($run, $snapshot, 'missing_price', 'No market observation is available for this instrument.');
        }

        if ($observation->review?->decision !== 'accepted') {
            $status = $observation->review?->decision === 'quarantined' ? 'quarantined_price' : 'unreviewed_price';

            return $this->recordException($run, $snapshot, $status, 'The latest market observation has not been independently accepted.');
        }

        if ($observation->quote_currency_code !== $portfolio->base_currency_code) {
            return $this->recordException($run, $snapshot, 'currency_mismatch', 'The instrument quote currency differs from the portfolio base currency; no FX conversion is performed.');
        }

        if ($this->freshness->classify($observation)['status'] !== 'fresh') {
            return $this->recordException($run, $snapshot, 'stale_price', 'The latest accepted market observation is outside its configured freshness window.');
        }

        if ($observation->last_price === null) {
            return $this->recordException($run, $snapshot, 'missing_price', 'The accepted market observation does not contain a last-traded price.');
        }

        $calculation = DB::selectOne(
            'SELECT CAST(? AS NUMERIC) * CAST(? AS NUMERIC) AS amount',
            [$snapshot->quantity, $observation->last_price],
        );

        return PortfolioValuationLine::create([
            'uuid' => (string) Str::uuid(),
            'valuation_run_id' => $run->id,
            'position_snapshot_id' => $snapshot->id,
            'instrument_id' => $snapshot->instrument_id,
            'market_observation_id' => $observation->id,
            'quantity' => $snapshot->quantity,
            'unit_price' => $observation->last_price,
            'quote_currency_code' => $observation->quote_currency_code,
            'market_value_amount' => (string) $calculation->amount,
            'status' => 'valued',
        ]);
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
