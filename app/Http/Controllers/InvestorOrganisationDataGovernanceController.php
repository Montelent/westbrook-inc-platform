<?php

namespace App\Http\Controllers;

use App\Services\InvestorOrganisationDataGovernanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvestorOrganisationDataGovernanceController
{
    public function index(Request $request,InvestorOrganisationDataGovernanceService $service): Response
    {
        abort_unless($request->user()->can('investor.portal.access'),403);
        return Inertia::render('Investor/DataGovernance',[...$service->workspace($request->user()),
            'canManage'=>$request->user()->can('investor.organisations.manage.own'),
            'canReview'=>$request->user()->can('investor.organisations.data-governance.review')]);
    }

    public function createActivity(Request $request,string $organisation,InvestorOrganisationDataGovernanceService $service): RedirectResponse
    {
        $data=$request->validate(['activity_name'=>['required','string','min:3','max:160'],'purpose_description'=>['required','string','min:12','max:3000'],'lawful_basis_reference'=>['nullable','string','max:80'],'data_categories'=>['required','string','max:1200'],'data_subject_categories'=>['required','string','max:600'],'classification'=>['required','in:public,internal,confidential,restricted'],'retention_reference'=>['nullable','string','max:160'],'recipient_categories'=>['nullable','string','max:800'],'international_transfer_reference'=>['nullable','string','max:500']]);
        $service->createActivity($organisation,$data,$request->user(),$request);
        return back()->with('success','Processing activity created as a draft.');
    }

    public function submitActivity(Request $request,string $activity,InvestorOrganisationDataGovernanceService $service): RedirectResponse
    {
        $service->submitActivity($activity,$request->user(),$request);
        return back()->with('success','Processing activity submitted for independent review.');
    }

    public function reviewActivity(Request $request,string $activity,InvestorOrganisationDataGovernanceService $service): RedirectResponse
    {
        $data=$request->validate(['decision'=>['required','in:accepted,rejected'],'note'=>['required','string','min:8','max:1000']]);
        $service->reviewActivity($activity,$data['decision'],$data['note'],$request->user(),$request);
        return back()->with('success','Processing activity review recorded.');
    }

    public function recordConsent(Request $request,string $organisation,InvestorOrganisationDataGovernanceService $service): RedirectResponse
    {
        $data=$request->validate(['processing_activity_uuid'=>['nullable','uuid'],'consent_subject_reference'=>['required','string','min:3','max:160'],'purpose_reference'=>['required','string','min:3','max:160'],'notice_version'=>['required','string','max:80'],'consent_status'=>['required','in:granted,not_granted'],'captured_at'=>['required','date'],'capture_method'=>['required','in:portal,offline,imported,other'],'evidence_reference'=>['nullable','string','max:255']]);
        $service->recordConsent($organisation,$data,$request->user(),$request);
        return back()->with('success','Consent evidence metadata recorded.');
    }

    public function withdrawConsent(Request $request,string $consent,InvestorOrganisationDataGovernanceService $service): RedirectResponse
    {
        $service->withdrawConsent($consent,$request->user(),$request);
        return back()->with('success','Consent withdrawal metadata recorded.');
    }
}
