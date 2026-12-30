<?php

namespace App\Http\Controllers;

use App\Services\InvestorOrganisationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvestorOrganisationController
{
    public function index(Request $request, InvestorOrganisationService $service): Response
    {
        abort_unless($request->user()->can('investor.portal.access'), 403);
        return Inertia::render('Investor/Organisations', [
            ...$service->workspace($request->user()),
            'profileEligible' => $request->user()->investorProfile()->where('investor_type','institutional')->where('status','approved')->exists(),
            'permissions' => [
                'manageOwn' => $request->user()->can('investor.organisations.manage.own'),
                'review' => $request->user()->can('investor.organisations.review'),
            ],
        ]);
    }

    public function create(Request $request, InvestorOrganisationService $service): RedirectResponse
    {
        $service->create($request->user(), $request);
        return back()->with('success', 'Institutional organisation account submitted for independent review.');
    }

    public function requestMember(Request $request, string $organisation, InvestorOrganisationService $service): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required','email:rfc','max:254'],
            'access_role' => ['required','in:administrator,finance_contact,viewer'],
        ]);
        $service->requestMember($organisation, $data['email'], $data['access_role'], $request->user(), $request);
        return back()->with('success', 'Organisation membership request submitted for independent review.');
    }

    public function reviewOrganisation(Request $request, string $organisation, InvestorOrganisationService $service): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required','in:approve,reject'],'note' => ['required','string','min:8','max:500']]);
        $service->reviewOrganisation($organisation, $data['decision'], $data['note'], $request->user(), $request);
        return back()->with('success', 'Organisation account review recorded.');
    }

    public function reviewMembership(Request $request, string $membership, InvestorOrganisationService $service): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required','in:approve,reject'],'note' => ['required','string','min:8','max:500']]);
        $service->reviewMembership($membership, $data['decision'], $data['note'], $request->user(), $request);
        return back()->with('success', 'Organisation membership review recorded.');
    }

    public function recertify(Request $request, string $membership, InvestorOrganisationService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required','in:retain,revoke'],
            'note' => ['required','string','min:8','max:500'],
        ]);
        $service->recertify($membership, $data['decision'], $data['note'], $request->user(), $request);
        return back()->with('success', 'Organisation membership access review recorded.');
    }

    public function revokeMember(Request $request, string $membership, InvestorOrganisationService $service): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required','string','min:8','max:500']]);
        $service->revokeMember($membership, $data['reason'], $request->user(), $request);
        return back()->with('success', 'Organisation member access revoked.');
    }
}
