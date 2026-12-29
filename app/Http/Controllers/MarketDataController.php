<?php

namespace App\\Http\\Controllers;

use App\\Models\\MarketDataObservation;
use App\\Models\\MarketInstrument;
use App\\Services\\MarketDataObservationService;\nuse App\\Services\\MarketInstrumentService;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Inertia\\Inertia;
use Inertia\\Response;

class MarketDataController
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('market.data.read'), 403);

        return Inertia::render('MarketData/Index', [
            'instruments' => MarketInstrument::query()->with('quoteCurrency:code,name')
                ->orderBy('symbol')->paginate(50)->withQueryString(),
            'observations' => MarketDataObservation::query()->with('instrument:id,uuid,symbol,name,asset_class,venue')
                ->latest('observed_at')->limit(100)->get(),
            'permissions' => ['ingest' => $user->can('market.observations.ingest'), 'manageInstruments' => $user->can('market.instruments.manage')],
        ]);
    }

    public function createInstrument(Request $request, MarketInstrumentService $service): RedirectResponse\n    {\n        $service->create($request->all(), $request->user(), $request);\n\n        return back()->with('success', 'Market instrument registered.');\n    }\n\n    public function record(Request $request, MarketDataObservationService $service): RedirectResponse
    {
        $service->record($request->all(), $request->user(), $request);

        return back()->with('success', 'Market observation recorded for quality review.');
    }
}
