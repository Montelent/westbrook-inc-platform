<?php

namespace App\Http\Controllers;

use App\Models\MarketDataObservation;
use App\Models\MarketInstrument;
use App\Services\MarketDataFreshnessService;
use App\Services\MarketDataObservationService;
use App\Services\MarketInstrumentService;
use App\Services\MarketObservationReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MarketDataController
{
    public function index(Request $request, MarketDataFreshnessService $freshness): Response
    {
        $user = $request->user();
        abort_unless($user->can('market.data.read'), 403);

        return Inertia::render('MarketData/Index', [
            'instruments' => MarketInstrument::query()->with('quoteCurrency:code,name')
                ->orderBy('symbol')->paginate(50)->withQueryString(),
            'observations' => MarketDataObservation::query()->with('instrument:id,uuid,symbol,name,asset_class,venue')
                ->with('review')->latest('observed_at')->limit(100)->get()
                ->map(function (MarketDataObservation $observation) use ($freshness): array {
                    return [...$observation->toArray(), 'freshness' => $freshness->classify($observation)];
                }),
            'permissions' => ['ingest' => $user->can('market.observations.ingest'), 'manageInstruments' => $user->can('market.instruments.manage'), 'review' => $user->can('market.observations.review')],
        ]);
    }

    public function createInstrument(Request $request, MarketInstrumentService $service): RedirectResponse
    {
        $service->create($request->all(), $request->user(), $request);

        return back()->with('success', 'Market instrument registered.');
    }

    public function review(Request $request, string $observation, MarketObservationReviewService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:accept,quarantine'],
            'note' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        $service->review($observation, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Market observation quality review recorded.');
    }

    public function record(Request $request, MarketDataObservationService $service): RedirectResponse
    {
        $service->record($request->all(), $request->user(), $request);

        return back()->with('success', 'Market observation recorded for quality review.');
    }
}
