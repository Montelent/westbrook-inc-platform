<?php

namespace App\Http\Controllers;

use App\Services\InvestorOrganisationObligationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvestorOrganisationObligationController
{
    public function index(Request $request, InvestorOrganisationObligationService $service): Response
    {
        abort_unless($request->user()->can('investor.portal.access'), 403);
        return Inertia::render('Investor/OrganisationObligations', [...$service->workspace($request->user()), 'canSubmit' => $request->user()->can('investor.organisations.manage.own'), 'canReview' => $request->user()->can('investor.organisations.obligations.review')]);
    }

    public function submit(Request $request, string $organisation, InvestorOrganisationObligationService $service): RedirectResponse
    {
        $data = $request->validate([
            'obligation_type' => ['required','in:regulatory_filing,licence,governance,disclosure,tax,other'],
            'title' => ['required','string','min:3','max:180'], 'description' => ['required','string','min:8','max:5000'],
            'jurisdiction' => ['required','string','min:2','max:120'], 'authority_reference' => ['nullable','string','max:180'],
            'due_date' => ['nullable','date'], 'frequency' => ['required','in:one_off,monthly,quarterly,semiannual,annual,ongoing'],
            'responsible_user_id' => ['nullable','integer','exists:users,id'], 'supporting_evidence_uuid' => ['nullable','uuid'],
        ]);
        $service->submit($organisation, $data, $request->user(), $request);
        return back()->with('success', 'Obligation record submitted for independent review.');
    }

    public function review(Request $request, string $obligation, InvestorOrganisationObligationService $service): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required','in:accepted,quarantined,rejected'], 'note' => ['required','string','min:8','max:500']]);
        $service->review($obligation, $data['decision'], $data['note'], $request->user(), $request);
        return back()->with('success', 'Obligation review recorded.');
    }
}
