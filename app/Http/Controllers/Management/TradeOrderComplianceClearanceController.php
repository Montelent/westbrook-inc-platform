<?php

namespace App\Http\Controllers\Management;

use App\Models\TradeOrderInstruction;
use App\Services\TradeOrderComplianceClearanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TradeOrderComplianceClearanceController
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('trading.compliance.clearance.read'), 403);

        return Inertia::render('Trading/ComplianceClearances', [
            'currentUserId' => $request->user()->id,
            'orders' => TradeOrderInstruction::query()
                ->with([
                    'portfolio:id,portfolio_code,name',
                    'instrument:id,symbol,name',
                    'creator:id,name',
                    'complianceClearances.review.reviewer:id,name',
                    'complianceClearances.assessor:id,name',
                ])
                ->whereIn('status', ['draft','in_review'])
                ->latest()
                ->limit(200)
                ->get(),
        ]);
    }

    public function record(Request $request, string $order, TradeOrderComplianceClearanceService $service): RedirectResponse
    {
        $service->record($request->all(), $order, $request->user(), $request);

        return back()->with('success', 'Trade compliance screening evidence recorded for independent review.');
    }

    public function review(Request $request, string $clearance, TradeOrderComplianceClearanceService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:accept,quarantine'],
            'note' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        $service->review($clearance, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Trade compliance clearance review recorded.');
    }
}
