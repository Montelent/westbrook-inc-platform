<?php

namespace App\\Http\\Controllers;

use App\\Services\\InvestorOrganisationPrivacyRequestService;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Inertia\\Inertia;
use Inertia\\Response;

class InvestorOrganisationPrivacyRequestController
{
    public function index(Request $request, InvestorOrganisationPrivacyRequestService $service): Response
    {
        abort_unless($request->user()->can('investor.portal.access'),403);
        return Inertia::render('Investor/PrivacyRequests',[...$service->workspace($request->user()),
            'canSubmit'=>$request->user()->can('investor.organisations.manage.own'),
            'canReview'=>$request->user()->can('investor.organisations.privacy.requests.review')]);
    }

    public function submit(Request $request,string $organisation,InvestorOrganisationPrivacyRequestService $service): RedirectResponse
    {
        $data=$request->validate(['request_type'=>['required','in:access_copy,correction,restriction,disclosure'],'description'=>['required','string','min:12','max:3000']]);
        $service->submit($organisation,$data,$request->user(),$request);
        return back()->with('success','Privacy request submitted for independent review.');
    }

    public function review(Request $request,string $privacyRequest,InvestorOrganisationPrivacyRequestService $service): RedirectResponse
    {
        $data=$request->validate(['decision'=>['required','in:accepted,rejected,information_required'],'note'=>['required','string','min:8','max:1000']]);
        $service->review($privacyRequest,$data['decision'],$data['note'],$request->user(),$request);
        return back()->with('success','Privacy request review recorded.');
    }
}
