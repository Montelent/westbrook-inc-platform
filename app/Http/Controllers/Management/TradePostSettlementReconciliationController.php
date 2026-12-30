<?php

namespace App\Http\Controllers\Management;

use App\Services\TradePostSettlementReconciliationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TradePostSettlementReconciliationController
{
    public function record(Request $request, string $statementMatch, TradePostSettlementReconciliationService $service): RedirectResponse
    {
        $service->record($request->all(), $statementMatch, $request->user(), $request);

        return back()->with('success', 'Actual post-settlement position and cash snapshots recorded for independent review.');
    }

    public function review(Request $request, string $reconciliation, TradePostSettlementReconciliationService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:accept,quarantine'],
            'note' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        $service->review($reconciliation, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Post-settlement portfolio reconciliation review recorded.');
    }
}
