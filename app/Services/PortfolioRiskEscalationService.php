<?php

namespace App\Services;

use App\Models\InvestmentPortfolio;
use App\Models\RiskObservation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PortfolioRiskEscalationService
{
    public function __construct(
        private readonly PortfolioExposureAnalyticsService $exposureAnalytics,
        private readonly PortfolioRiskLimitAssessmentService $limitAssessments,
        private readonly RiskManagementService $riskManagement,
    ) {}

    public function createFromBreach(
        string $portfolioUuid,
        string $metricKey,
        string $severity,
        string $description,
        User $actor,
        Request $request,
    ): RiskObservation {
        abort_unless($actor->hasPermissionTo('risk.observations.create') || $actor->hasRole('super-admin'), 403);
        abort_unless($actor->status === 'active', 403);
        abort_unless(in_array($metricKey, [
            'portfolio.max_single_instrument_weight',
            'portfolio.instrument_hhi',
        ], true), 422);
        abort_unless(in_array($severity, ['low', 'medium', 'high', 'critical'], true), 422);
        abort_unless(strlen(trim($description)) >= 8 && strlen($description) <= 5000, 422);

        return DB::transaction(function () use ($portfolioUuid, $metricKey, $severity, $description, $actor, $request): RiskObservation {
            $portfolio = InvestmentPortfolio::query()->lockForUpdate()->where('uuid', $portfolioUuid)->firstOrFail();
            abort_unless($portfolio->status === 'active', 422, 'Only active portfolios can be escalated.');

            $exposure = $this->exposureAnalytics->forPortfolio($portfolio);
            $assessments = $this->limitAssessments->assess($portfolio, $exposure);
            $assessment = collect($assessments)->firstWhere('metric_key', $metricKey);
            abort_unless($assessment && $assessment['status'] === 'breach', 409, 'A current approved-limit breach is required to create this risk observation.');

            $sourceReference = 'portfolio-valuation:'.$exposure['valuation_run_uuid'].':'.$metricKey;
            $duplicate = RiskObservation::query()
                ->where('metric_key', $metricKey)
                ->where('scope_type', 'portfolio')
                ->where('scope_reference', $portfolio->portfolio_code)
                ->where('source_reference', $sourceReference)
                ->exists();
            abort_unless(! $duplicate, 409, 'A risk observation has already been created for this valuation breach.');

            return $this->riskManagement->createObservation([
                'metric_key' => $metricKey,
                'scope_type' => 'portfolio',
                'scope_reference' => $portfolio->portfolio_code,
                'observed_value' => $assessment['observed_value'],
                'unit' => $assessment['unit'],
                'observed_at' => $exposure['valuation_date'],
                'severity_label' => $severity,
                'source_reference' => $sourceReference,
                'description' => $description,
            ], $actor, $request);
        });
    }
}
