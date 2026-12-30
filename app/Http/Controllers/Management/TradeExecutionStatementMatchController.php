<?php

namespace App\Http\Controllers\Management;

use App\Services\TradeExecutionStatementMatchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TradeExecutionStatementMatchController
{
    public function record(Request $request, string $fill, TradeExecutionStatementMatchService $service): RedirectResponse
    {
        $match = $service->record($request->all(), $fill, $request->user(), $request);

        return back()->with('success', $match->match_status === 'matched'
            ? 'Official statement line matched the accepted fill and settlement; independent review is required.'
            : 'Statement line mismatch recorded and retained for investigation.');
    }

    public function review(Request $request, string $match, TradeExecutionStatementMatchService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:accept,quarantine'],
            'note' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        $service->review($match, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Official statement reconciliation review recorded.');
    }
}
