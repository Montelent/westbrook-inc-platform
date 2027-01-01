<?php

namespace App\Http\Controllers;

use App\Services\InvestorOrganisationEvidenceRetentionService;
use App\Services\InvestorOrganisationEvidenceDisposalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvestorOrganisationEvidenceRetentionController
{
    public function index(Request $request, InvestorOrganisationEvidenceRetentionService $service): Response
    {
        abort_unless($request->user()->can('investor.portal.access'),403);
        return Inertia::render('Investor/EvidenceRetention',[
            ...$service->workspace($request->user()),
            'canManage'=>$request->user()->can('investor.organisations.manage.own'),
            'canReview'=>$request->user()->can('investor.organisations.evidence.retention.review'),
            'canExecuteDisposal'=>$request->user()->can('investor.organisations.evidence.disposal.execute'),
        ]);
    }

    public function createPolicy(Request $request,string $organisation,InvestorOrganisationEvidenceRetentionService $service): RedirectResponse
    {
        $data=$request->validate([
            'policy_code'=>['required','string','alpha_dash','max:60'],
            'title'=>['required','string','min:4','max:160'],
            'description'=>['nullable','string','max:2000'],
            'retention_days'=>['required','integer','min:1','max:36500'],
            'effective_on'=>['required','date'],
        ]);
        $service->createPolicy($organisation,$data,$request->user(),$request);
        return back()->with('success','Retention policy submitted for independent review.');
    }

    public function reviewPolicy(Request $request,string $policy,InvestorOrganisationEvidenceRetentionService $service): RedirectResponse
    {
        $data=$request->validate(['decision'=>['required','in:active,rejected'],'note'=>['required','string','min:8','max:500']]);
        $service->reviewPolicy($policy,$data['decision'],$data['note'],$request->user(),$request);
        return back()->with('success','Retention policy review recorded.');
    }

    public function applyPolicy(Request $request,string $evidence,InvestorOrganisationEvidenceRetentionService $service): RedirectResponse
    {
        $data=$request->validate(['policy_uuid'=>['required','uuid']]);
        $service->applyPolicy($evidence,$data['policy_uuid'],$request->user(),$request);
        return back()->with('success','Retention policy applied to evidence.');
    }

    public function requestAction(Request $request,string $record,InvestorOrganisationEvidenceRetentionService $service): RedirectResponse
    {
        $data=$request->validate(['action'=>['required','in:archive,dispose,place_hold,release_hold'],'note'=>['required','string','min:8','max:500']]);
        $service->requestAction($record,$data['action'],$data['note'],$request->user(),$request);
        return back()->with('success','Evidence lifecycle action submitted for independent review.');
    }

    public function executeDisposal(Request $request,string $record,InvestorOrganisationEvidenceDisposalService $service): RedirectResponse
    {
        $data=$request->validate(['note'=>['required','string','min:8','max:500']]);
        $service->execute($record,$data['note'],$request->user(),$request);
        return back()->with('success','Authorised evidence disposal executed and recorded.');
    }

    public function reviewAction(Request $request,string $record,InvestorOrganisationEvidenceRetentionService $service): RedirectResponse
    {
        $data=$request->validate(['decision'=>['required','in:approve,reject'],'note'=>['required','string','min:8','max:500']]);
        $service->reviewAction($record,$data['decision'],$data['note'],$request->user(),$request);
        return back()->with('success','Evidence lifecycle decision recorded.');
    }
}
