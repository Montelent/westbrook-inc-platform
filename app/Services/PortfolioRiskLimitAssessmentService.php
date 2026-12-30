<?php

namespace App\Services;

use App\Models\InvestmentPortfolio;
use App\Models\RiskLimit;
use Illuminate\Support\Facades\DB;

class PortfolioRiskLimitAssessmentService
{
    /**
     * Compare only the two explicitly defined concentration metrics with approved
     * portfolio-scoped maximum thresholds. This does not create alerts or risk observations.
     */
    public function assess(InvestmentPortfolio $portfolio, ?array $exposure): array
    {
        $definitions = [
            'portfolio.max_single_instrument_weight' => [
                'label' => 'Maximum single-instrument weight',
                'unit' => '%',
                'value_key' => 'max_single_instrument_weight',
            ],
            'portfolio.instrument_hhi' => [
                'label' => 'Instrument concentration HHI',
                'unit' => 'hhi',
                'value_key' => 'instrument_hhi',
            ],
        ];

        if (! $exposure) {
            return collect($definitions)->map(fn (array $definition, string $metric): array => [
                'metric_key' => $metric,
                'label' => $definition['label'],
                'status' => 'metric_unavailable',
                'reason' => 'No accepted complete valuation is available.',
                'observed_value' => null,
                'threshold_value' => null,
                'unit' => $definition['unit'],
            ])->values()->all();
        }

        $limits = RiskLimit::query()
            ->where('scope_type', 'portfolio')
            ->where('scope_reference', $portfolio->portfolio_code)
            ->where('status', 'approved')
            ->whereDate('effective_from', '<=', $exposure['valuation_date'])
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $exposure['valuation_date']))
            ->whereIn('metric_key', array_keys($definitions))
            ->orderByDesc('effective_from')
            ->get();

        return collect($definitions)->map(function (array $definition, string $metric) use ($limits, $exposure): array {
            $metricLimits = $limits->where('metric_key', $metric);
            if ($metricLimits->isEmpty()) {
                return [
                    'metric_key' => $metric,
                    'label' => $definition['label'],
                    'status' => 'policy_missing',
                    'reason' => 'No approved, effective portfolio-scoped risk limit is configured.',
                    'observed_value' => $exposure[$definition['value_key']] ?? null,
                    'threshold_value' => null,
                    'unit' => $definition['unit'],
                ];
            }

            $latestEffectiveDate = $metricLimits->first()->effective_from->toDateString();
            $latestLimits = $metricLimits->filter(
                fn (RiskLimit $limit): bool => $limit->effective_from->toDateString() === $latestEffectiveDate,
            );
            if ($latestLimits->count() !== 1) {
                return [
                    'metric_key' => $metric,
                    'label' => $definition['label'],
                    'status' => 'policy_ambiguous',
                    'reason' => 'Multiple approved limits share the latest effective date.',
                    'observed_value' => $exposure[$definition['value_key']] ?? null,
                    'threshold_value' => null,
                    'unit' => $definition['unit'],
                ];
            }

            $limit = $latestLimits->first();
            if ($limit->unit !== $definition['unit']) {
                return [
                    'metric_key' => $metric,
                    'label' => $definition['label'],
                    'status' => 'unit_mismatch',
                    'reason' => 'The approved risk-limit unit does not match the supported metric unit.',
                    'observed_value' => $exposure[$definition['value_key']] ?? null,
                    'threshold_value' => (string) $limit->threshold_value,
                    'unit' => $limit->unit,
                ];
            }

            $observed = $exposure[$definition['value_key']] ?? null;
            if ($observed === null) {
                return [
                    'metric_key' => $metric,
                    'label' => $definition['label'],
                    'status' => 'metric_unavailable',
                    'reason' => 'The selected valuation does not provide this metric.',
                    'observed_value' => null,
                    'threshold_value' => (string) $limit->threshold_value,
                    'unit' => $definition['unit'],
                ];
            }

            $comparison = DB::selectOne(
                'SELECT CASE WHEN CAST(? AS NUMERIC) <= CAST(? AS NUMERIC) THEN 1 ELSE 0 END AS within_limit',
                [(string) $observed, (string) $limit->threshold_value],
            );

            $withinLimit = (int) $comparison->within_limit === 1;

            return [
                'metric_key' => $metric,
                'label' => $definition['label'],
                'status' => $withinLimit ? 'within_limit' : 'breach',
                'reason' => $withinLimit
                    ? 'Observed concentration is at or below the approved maximum.'
                    : 'Observed concentration exceeds the approved maximum.',
                'observed_value' => (string) $observed,
                'threshold_value' => (string) $limit->threshold_value,
                'unit' => $definition['unit'],
                'risk_limit_uuid' => $limit->uuid,
                'effective_from' => $limit->effective_from->toDateString(),
            ];
        })->values()->all();
    }
}
