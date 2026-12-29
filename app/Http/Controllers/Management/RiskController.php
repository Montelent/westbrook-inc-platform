<?php

namespace App\Http\Controllers\Management;

use App\Models\Currency;
use App\Models\RiskLimit;
use App\Models\RiskObservation;
use App\Services\RiskManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;

class RiskController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Portals/Risk', [
            'riskLimits' => RiskLimit::query()
                ->with(['creator:id,name', 'reviewer:id,name', 'revisionOf:id,uuid,metric_key,status'])
                ->latest()
                ->limit(100)
                ->get(),
            'observations' => RiskObservation::query()
                ->with(['creator:id,name', 'resolver:id,name'])
                ->latest('observed_at')
                ->limit(100)
                ->get(),
            'currencies' => Currency::query()->where('is_active', true)->orderBy('code')->get(['code', 'name']),
            'currentUserId' => $user->id,
            'abilities' => [
                'manageLimits' => $user->can('risk.limits.manage'),
                'reviewLimits' => $user->can('risk.limits.review'),
                'createObservations' => $user->can('risk.observations.create'),
                'reviewObservations' => $user->can('risk.observations.review'),
            ],
            'dataNotice' => 'Risk limits are approved policy settings, not live breach calculations. Observations on this page are manually recorded and are not automated alerts.',
        ]);
    }

    public function createLimit(Request $request, RiskManagementService $service): RedirectResponse
    {
        $service->createLimit($request->all(), $request->user(), $request);

        return back()->with('success', 'Risk limit draft created. Submit it for independent review.');
    }

    public function submitLimit(Request $request, string $riskLimit, RiskManagementService $service): RedirectResponse
    {
        $service->submitLimit($riskLimit, $request->user(), $request);

        return back()->with('success', 'Risk limit submitted for independent review.');
    }

    public function reviewLimit(Request $request, string $riskLimit, RiskManagementService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $service->reviewLimit($riskLimit, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Risk limit review recorded.');
    }

    public function retireLimit(Request $request, string $riskLimit, RiskManagementService $service): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:8', 'max:500']]);
        $service->retireLimit($riskLimit, $data['reason'], $request->user(), $request);

        return back()->with('success', 'Approved risk limit retired. Its history remains preserved.');
    }

    public function createObservation(Request $request, RiskManagementService $service): RedirectResponse
    {
        $service->createObservation($request->all(), $request->user(), $request);

        return back()->with('success', 'Manual risk observation recorded.');
    }

    public function reviewObservation(Request $request, string $observation, RiskManagementService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:under_review,resolve,dismiss'],
            'note' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        $service->reviewObservation($observation, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Risk observation review status updated.');
    }
}
