<?php

namespace App\Http\Controllers\Management;

use App\Services\TradeExecutionSettlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TradeExecutionSettlementController
{
    public function record(Request $request, string $fill, TradeExecutionSettlementService $service): RedirectResponse
    {
        $service->record($request->all(), $fill, $request->user(), $request);

        return back()->with('success', 'External settlement report recorded for independent review. No cash movement was initiated by the platform.');
    }

    public function review(Request $request, string $settlement, TradeExecutionSettlementService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:accept,quarantine'],
            'note' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        $service->review($settlement, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Settlement report review recorded.');
    }
}
