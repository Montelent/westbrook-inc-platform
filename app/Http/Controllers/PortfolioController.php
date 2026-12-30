<?php

namespace App\Http\Controllers;

use App\Models\Currency;
use App\Models\InvestmentPortfolio;
use App\Models\InvestorProfile;
use App\Models\InvestorOrganisationMembership;
use App\Models\MarketInstrument;
use App\Services\InvestmentPortfolioService;
use App\Services\PortfolioPositionSnapshotService;
use App\Services\PortfolioPositionReviewService;
use App\Services\PortfolioActivationService;
use App\Services\PortfolioValuationService;
use App\Services\PortfolioValuationReviewService;
use App\Services\PortfolioValuationAnalyticsService;
use App\Services\PortfolioExposureAnalyticsService;
use App\Services\PortfolioRiskLimitAssessmentService;
use App\Services\PortfolioRiskEscalationService;
use App\Services\PortfolioValuationExportService;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PortfolioController
{
    public function index(Request $request, PortfolioValuationAnalyticsService $analytics, PortfolioExposureAnalyticsService $exposure, PortfolioRiskLimitAssessmentService $riskAssessment): Response
    {
        $user = $request->user();
        $canReadAll = $user->can('portfolio.read');
        $canReadOwn = $user->can('investor.portfolio.read');
        abort_unless($canReadAll || $canReadOwn, 403);

        $query = InvestmentPortfolio::query()
            ->with(['investorProfile:id,uuid,investor_code,user_id,legal_name,status', 'baseCurrency:code,name'])
            ->latest();

        if ($canReadAll) {
            $query->with(['investorProfile.user:id,name,email', 'reviewer:id,name'])
                ->with(['positions' => fn ($positions) => $positions->with(['instrument:id,uuid,symbol,name,asset_class,quote_currency_code', 'review'])->latest('as_of_date')->limit(30)]);
        } else {
            $query->where('status', 'active')
                ->with(['positions' => fn ($positions) => $positions->with(['instrument:id,uuid,symbol,name,asset_class,quote_currency_code', 'review'])->latest('as_of_date')->limit(100)]);
        }

        if ($user->can('portfolio.valuation.read')) {
            $query->with(['valuations' => fn ($valuations) => $valuations->with(['lines.instrument:id,symbol,name', 'lines.referenceRate:id,base_currency_code,quote_currency_code,rate,effective_at', 'review'])->latest('generated_at')->limit(5)]);
        }

        if (! $canReadAll) {
            $profile = InvestorProfile::query()->where('user_id', $user->id)->where('status', 'approved')->first();
            $organisationIds = InvestorOrganisationMembership::query()
                ->where('user_id', $user->id)
                ->where('status', 'approved')
                ->whereHas('organisation', fn ($organisation) => $organisation->where('status', 'approved')->whereHas('primaryProfile', fn ($profileQuery) => $profileQuery->where('status', 'approved')))
                ->pluck('organisation_account_id');
            abort_unless($profile || $organisationIds->isNotEmpty(), 403);
            $query->where(function ($scope) use ($profile, $organisationIds): void {
                if ($profile) $scope->where('investor_profile_id', $profile->id);
                if ($organisationIds->isNotEmpty()) {
                    if ($profile) $scope->orWhereIn('organisation_account_id', $organisationIds);
                    else $scope->whereIn('organisation_account_id', $organisationIds);
                }
            });
        }

        $portfolios = $query->paginate(25)->withQueryString();

        if (! $canReadAll) {
            $portfolios->getCollection()->each(function (InvestmentPortfolio $portfolio): void {
                $portfolio->makeHidden(['created_by', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_at']);
                $visiblePositions = $portfolio->positions
                    ->groupBy('instrument_id')
                    ->flatMap(function ($snapshots) {
                        $latestDate = $snapshots->first()->as_of_date->toDateString();
                        $latest = $snapshots->filter(fn ($snapshot) => $snapshot->as_of_date->toDateString() === $latestDate);
                        if ($latest->count() !== 1) {
                            return [];
                        }

                        $snapshot = $latest->first();
                        if ($snapshot->review?->decision !== 'accepted' || $snapshot->review->reviewed_at->gt(now())) {
                            return [];
                        }

                        return [[
                            'uuid' => $snapshot->uuid,
                            'as_of_date' => $snapshot->as_of_date->toDateString(),
                            'quantity' => (string) $snapshot->quantity,
                            'quality_status' => 'accepted',
                            'review' => ['decision' => 'accepted'],
                            'instrument' => [
                                'uuid' => $snapshot->instrument->uuid,
                                'symbol' => $snapshot->instrument->symbol,
                                'name' => $snapshot->instrument->name,
                                'asset_class' => $snapshot->instrument->asset_class,
                                'quote_currency_code' => $snapshot->instrument->quote_currency_code,
                            ],
                        ]];
                    });
                $portfolio->setRelation('positions', $visiblePositions->values());
            });
        }

        if ($user->can('portfolio.valuation.read')) {
            $portfolios->getCollection()->each(function (InvestmentPortfolio $portfolio) use ($analytics): void {
                $portfolio->setAttribute('valuation_analytics', $analytics->forPortfolio($portfolio));
            });
        }
        if ($user->can('portfolio.exposure.read')) {
            $portfolios->getCollection()->each(function (InvestmentPortfolio $portfolio) use ($exposure, $riskAssessment, $user): void {
                $exposureData = $exposure->forPortfolio($portfolio);
                $portfolio->setAttribute('exposure_analytics', $exposureData);
                if ($user->can('portfolio.risk.assessment.read')) {
                    $portfolio->setAttribute('risk_assessments', $riskAssessment->assess($portfolio, $exposureData));
                }
            });
        }

        return Inertia::render('Portfolios/Index', [
            'portfolios' => $portfolios,
            'investorProfiles' => $canReadAll
                ? InvestorProfile::query()->where('status', 'approved')->orderBy('investor_code')->get(['uuid', 'investor_code', 'legal_name'])
                : [],
            'instruments' => $canReadAll
                ? MarketInstrument::query()->where('is_active', true)->orderBy('symbol')->get(['uuid', 'symbol', 'name', 'quote_currency_code'])
                : [],
            'currencies' => $canReadAll
                ? Currency::query()->where('is_active', true)->orderBy('code')->get(['code', 'name'])
                : [],
            'permissions' => [
                'manage' => $user->can('portfolio.manage'),
                'recordPositions' => $user->can('portfolio.positions.record'),
                'reviewPositions' => $user->can('portfolio.positions.review'),
                'approve' => $user->can('portfolio.approve'),
                'runValuation' => $user->can('portfolio.valuation.run'),
                'readValuations' => $user->can('portfolio.valuation.read'),
                'readExposure' => $user->can('portfolio.exposure.read'),
                'readRiskAssessments' => $user->can('portfolio.risk.assessment.read'),
                'createRiskObservation' => $user->can('risk.observations.create'),
                'exportValuations' => $user->can('portfolio.reports.export'),
                'reviewValuations' => $user->can('portfolio.valuation.review'),
                'readAll' => $canReadAll,
            ],
        ]);
    }

    public function create(Request $request, InvestmentPortfolioService $service): RedirectResponse
    {
        $service->create($request->all(), $request->user(), $request);

        return back()->with('success', 'Investment portfolio created as a draft.');
    }

    public function recordPosition(Request $request, string $portfolio, PortfolioPositionSnapshotService $service): RedirectResponse
    {
        $service->record($request->all(), $portfolio, $request->user(), $request);

        return back()->with('success', 'Portfolio position snapshot recorded for independent review.');
    }

    public function exportValuation(Request $request, string $portfolio, string $run, PortfolioValuationExportService $service): StreamedResponse
    {
        return $service->download($portfolio, $run, $request->user(), $request);
    }

    public function createRiskObservation(Request $request, string $portfolio, PortfolioRiskEscalationService $service): RedirectResponse
    {
        $data = $request->validate([
            'metric_key' => ['required', 'in:portfolio.max_single_instrument_weight,portfolio.instrument_hhi'],
            'severity_label' => ['required', 'in:low,medium,high,critical'],
            'description' => ['required', 'string', 'min:8', 'max:5000'],
        ]);
        $service->createFromBreach($portfolio, $data['metric_key'], $data['severity_label'], $data['description'], $request->user(), $request);

        return back()->with('success', 'Risk observation created from the selected portfolio limit breach.');
    }

    public function reviewValuation(Request $request, string $run, PortfolioValuationReviewService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:accept,quarantine'],
            'note' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        $service->review($run, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Indicative valuation review recorded.');
    }

    public function runValuation(Request $request, string $portfolio, PortfolioValuationService $service): RedirectResponse
    {
        $service->run($portfolio, $request->all(), $request->user(), $request);

        return back()->with('success', 'Indicative portfolio valuation run generated. Review all exceptions before relying on the result.');
    }

    public function submitPortfolio(Request $request, string $portfolio, PortfolioActivationService $service): RedirectResponse
    {
        $service->submit($portfolio, $request->user(), $request);

        return back()->with('success', 'Portfolio submitted for independent approval.');
    }

    public function reviewPortfolio(Request $request, string $portfolio, PortfolioActivationService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        $service->review($portfolio, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Portfolio approval decision recorded.');
    }

    public function reviewPosition(Request $request, string $snapshot, PortfolioPositionReviewService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:accept,quarantine'],
            'note' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        $service->review($snapshot, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Portfolio position review recorded.');
    }
}
