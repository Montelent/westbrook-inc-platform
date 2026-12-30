<?php

namespace App\Http\Controllers\Management;

use App\Services\TradeExecutionFillService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TradeExecutionFillController
{
    public function record(Request $request, string $order, TradeExecutionFillService $service): RedirectResponse
    {
        $service->record($request->all(), $order, $request->user(), $request);

        return back()->with('success', 'External execution fill report recorded for independent review. The platform did not execute the trade.');
    }

    public function review(Request $request, string $fill, TradeExecutionFillService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:accept,quarantine'],
            'note' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        $service->review($fill, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Execution fill report review recorded.');
    }
}
