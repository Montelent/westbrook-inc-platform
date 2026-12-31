<?php

namespace App\Http\Controllers;

use App\Services\InvestorOrganisationOwnershipChangeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvestorOrganisationOwnershipChangeController
{
    public function index(Request $request, InvestorOrganisationOwnershipChangeService $service): Response
    {
        abort_unless($request->user()->can('investor.portal.access'), 403);
        return Inertia::render('Investor/OrganisationOwnershipChanges', [...$service->workspace($request->user()), 'canSubmit' => $request->user()->can('investor.organisations.manage.own'), 'canReview' => $request->user()->can('investor.organisations.changes.review')]);
    }

    public function submit(Request $request, string $organisation, InvestorOrganisationOwnershipChangeService $service): RedirectResponse
    {
        $data = $request->validate([
            'change_type' => ['required','in:new_owner,ownership_percentage_change,control_change,removal,correction'],
            'change_summary' => ['required','string','min:8','max:2000'], 'reason' => ['required','string','min:8','max:2000'],
            'current_control_party_uuid' => ['nullable','uuid'], 'proposed_control_party_uuid' => ['nullable','uuid'],
            'supporting_evidence_uuid' => ['nullable','uuid'], 'proposed_effective_date' => ['nullable','date'],
        ]);
        $service->submit($organisation, $data, $request->user(), $request);
        return back()->with('success', 'Ownership change submitted for independent review.');
    }

    public function review(Request $request, string $change, InvestorOrganisationOwnershipChangeService $service): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required','in:accepted,quarantined,rejected'], 'note' => ['required','string','min:8','max:500']]);
        $service->review($change, $data['decision'], $data['note'], $request->user(), $request);
        return back()->with('success', 'Ownership change review recorded.');
    }
}
