<?php

namespace App\Http\Controllers;

use App\Services\InvestorOrganisationControlService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvestorOrganisationControlController
{
    public function index(Request $request, InvestorOrganisationControlService $service): Response
    {
        abort_unless($request->user()->can('investor.portal.access'), 403);
        return Inertia::render('Investor/OrganisationControl', [
            ...$service->workspace($request->user()),
            'canDeclare' => $request->user()->can('investor.organisations.manage.own'),
            'canReview' => $request->user()->can('investor.organisations.control.review'),
        ]);
    }

    public function declare(Request $request, string $organisation, InvestorOrganisationControlService $service): RedirectResponse
    {
        $data = $request->validate([
            'party_type' => ['required','in:beneficial_owner,director,authorised_representative,controller'],
            'legal_name' => ['required','string','min:2','max:180'],
            'identifier_reference' => ['nullable','string','max:180'],
            'country_code' => ['nullable','alpha','size:2'],
            'ownership_percentage' => ['nullable','numeric','gt:0','lte:100'],
            'control_basis' => ['nullable','string','max:120'],
            'effective_from' => ['nullable','date'],
            'effective_to' => ['nullable','date','after_or_equal:effective_from'],
            'supporting_evidence_uuid' => ['nullable','uuid'],
        ]);
        abort_if($data['party_type'] === 'beneficial_owner' && empty($data['ownership_percentage']), 422, 'Beneficial-owner declarations require an ownership percentage.');
        $service->declare($organisation, $data, $request->user(), $request);
        return back()->with('success', 'Ownership/control declaration submitted for independent review.');
    }

    public function review(Request $request, string $party, InvestorOrganisationControlService $service): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required','in:accepted,quarantined,rejected'], 'note' => ['required','string','min:8','max:500']]);
        $service->review($party, $data['decision'], $data['note'], $request->user(), $request);
        return back()->with('success', 'Ownership/control review recorded.');
    }
}
