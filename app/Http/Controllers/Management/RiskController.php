<?php

namespace App\Http\Controllers\Management;

use App\Http\Controllers\Controller;
use App\Models\RiskControl;
use App\Models\RiskObservation;
use App\Services\RiskControlService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RiskController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('risk.access'), 403);

        return Inertia::render('Portals/Risk', [
            'controls' => RiskControl::query()->with(['creator:id,name', 'reviewer:id,name'])
                ->orderByDesc('created_at')->paginate(25, ['*'], 'controls_page')->withQueryString(),
            'observations' => RiskObservation::query()->with([
                'control:id,uuid,control_key,version,name,metric_key,measurement_unit,comparator,threshold,currency_code',
                'recorder:id,name', 'verification.verifier:id,name', 'reviews.reviewer:id,name',
            ])->orderByDesc('observed_at')->paginate(25, ['*'], 'observations_page')->withQueryString(),
            'permissions' => [
                'create' => $request->user()->can('risk.controls.create'),
                'review' => $request->user()->can('risk.controls.review'),
                'retire' => $request->user()->can('risk.controls.retire'),
                'recordObservation' => $request->user()->can('risk.observations.record'),
                'verifyObservation' => $request->user()->can('risk.observations.verify'),
                'reviewObservation' => $request->user()->can('risk.observations.review'),
            ],
        ]);
    }

    public function createControl(Request $request, RiskControlService $service): RedirectResponse
    {
        $service->createControl($request->all(), $request->user(), $request);

        return back()->with('success', 'Risk control saved as a draft. Submit it for independent approval.');
    }

    public function submitControl(Request $request, string $control, RiskControlService $service): RedirectResponse
    {
        $service->submitControl($control, $request->user(), $request);

        return back()->with('success', 'Risk control submitted for independent approval.');
    }

    public function reviewControl(Request $request, string $control, RiskControlService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $service->reviewControl($control, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Risk control review recorded.');
    }

    public function retireControl(Request $request, string $control, RiskControlService $service): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:8', 'max:500']]);
        $service->retireControl($control, $data['reason'], $request->user(), $request);

        return back()->with('success', 'Risk control retired and retained for audit.');
    }


    public function reviewObservation(Request $request, string $observation, RiskControlService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:under_review,resolve,dismiss'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $service->reviewObservation($observation, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Risk observation review status recorded.');
    }

    public function verifyObservation(Request $request, string $observation, RiskControlService $service): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:8', 'max:500']]);
        $service->verifyObservation($observation, $data['note'], $request->user(), $request);

        return back()->with('success', 'Independent observation verification recorded.');
    }

    public function recordObservation(Request $request, RiskControlService $service): RedirectResponse
    {
        $service->recordObservation($request->all(), $request->user(), $request);

        return back()->with('success', 'Risk observation recorded with its source and verification status.');
    }
}
