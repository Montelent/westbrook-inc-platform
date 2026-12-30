<?php

namespace App\Http\Controllers\Management;

use App\Models\FinancialInsightDraft;
use App\Models\InvestmentPortfolio;
use App\Services\FinancialInsightService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FinancialInsightController
{
    public function index(Request $request, FinancialInsightService $service): Response
    {
        abort_unless($request->user()->can('financial.insights.read'), 403);

        return Inertia::render('FinancialIntelligence/Index', [
            'currentUserId' => $request->user()->id,
            'currentUserId' => $request->user()->id,
            'portfolios' => InvestmentPortfolio::query()->where('status', 'active')->orderBy('portfolio_code')->get(['uuid', 'portfolio_code', 'name', 'base_currency_code']),
            'drafts' => FinancialInsightDraft::query()
                ->with(['portfolio:id,uuid,portfolio_code,name', 'generator:id,name', 'review.reviewer:id,name'])
                ->latest('generated_at')
                ->limit(100)
                ->get(),
            'providerCodes' => $service->providerCodes(),
            'externalAiEnabled' => config('financial-intelligence.allow_external_ai') === true,
        ]);
    }

    public function generateSummary(Request $request, string $portfolio, FinancialInsightService $service): RedirectResponse
    {
        $service->generatePortfolioSummary($portfolio, $request->user(), $request);

        return back()->with('success', 'A provenance-backed deterministic portfolio insight draft was created for independent review.');
    }

    public function review(Request $request, string $insight, FinancialInsightService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        $service->review($insight, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Financial insight review recorded.');
    }
}
