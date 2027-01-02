<?php

namespace App\Http\Controllers;

use App\Services\InvestorPrivacyFulfilmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvestorPrivacyFulfilmentController
{
    public function index(Request $request,InvestorPrivacyFulfilmentService $service):Response
    {
        abort_unless($request->user()->can('investor.portal.access'),403);
        return Inertia::render('Investor/PrivacyFulfilment',[...$service->workspace($request->user())]);
    }
    public function start(Request $request,string $privacyRequest,InvestorPrivacyFulfilmentService $service):RedirectResponse
    { $d=$request->validate(['response_due_at'=>['nullable','date']]); $service->start($privacyRequest,$d,$request->user(),$request); return back()->with('success','Fulfilment case opened.'); }
    public function verify(Request $request,string $case,InvestorPrivacyFulfilmentService $service):RedirectResponse
    { $d=$request->validate(['decision'=>['required','in:verified,rejected'],'reference'=>['nullable','string','max:190'],'note'=>['required','string','min:8','max:1000']]); $service->verifyIdentity($case,$d['decision'],$d['reference']??null,$d['note'],$request->user(),$request); return back()->with('success','Identity evidence review recorded.'); }
    public function task(Request $request,string $case,InvestorPrivacyFulfilmentService $service):RedirectResponse
    { $d=$request->validate(['task_type'=>['required','string','max:48'],'data_source_reference'=>['nullable','string','max:190'],'assigned_to'=>['nullable','integer','exists:users,id'],'due_at'=>['nullable','date']]); $service->addTask($case,$d,$request->user(),$request); return back()->with('success','Discovery task created.'); }
    public function completeTask(Request $request,string $task,InvestorPrivacyFulfilmentService $service):RedirectResponse
    { $d=$request->validate(['note'=>['required','string','min:8','max:1000']]); $service->completeTask($task,$d['note'],$request->user(),$request); return back()->with('success','Discovery task completed.'); }
    public function disclosure(Request $request,string $case,InvestorPrivacyFulfilmentService $service):RedirectResponse
    { $d=$request->validate(['artifact_reference'=>['required','string','max:190'],'redaction_status'=>['required','in:completed'],'redaction_evidence_reference'=>['required','string','max:190'],'disclosure_method'=>['required','in:secure_portal,encrypted_transfer,physical_delivery'],'note'=>['required','string','min:8','max:1000']]); $service->createDisclosure($case,$d,$request->user(),$request); return back()->with('success','Disclosure submitted for independent approval.'); }
    public function approve(Request $request,string $disclosure,InvestorPrivacyFulfilmentService $service):RedirectResponse
    { $d=$request->validate(['decision'=>['required','in:approved,rejected'],'note'=>['required','string','min:8','max:1000']]); $service->approveDisclosure($disclosure,$d['decision'],$d['note'],$request->user(),$request); return back()->with('success','Disclosure decision recorded.'); }
    public function appeal(Request $request,string $privacyRequest,InvestorPrivacyFulfilmentService $service):RedirectResponse
    { $d=$request->validate(['reason'=>['required','string','min:12','max:2000']]); $service->appeal($privacyRequest,$d['reason'],$request->user(),$request); return back()->with('success','Appeal recorded.'); }
    public function dispatch(Request $request,string $case,InvestorPrivacyFulfilmentService $service):RedirectResponse
    { $d=$request->validate(['delivery_method'=>['required','in:secure_portal,encrypted_transfer,physical_delivery'],'recipient_reference'=>['required','string','max:190'],'dispatch_reference'=>['required','string','max:190'],'note'=>['required','string','min:8','max:1000']]); $service->dispatchResponse($case,$d,$request->user(),$request); return back()->with('success','Response dispatch recorded; independent confirmation is pending.'); }
    public function confirmDelivery(Request $request,string $delivery,InvestorPrivacyFulfilmentService $service):RedirectResponse
    { $d=$request->validate(['decision'=>['required','in:confirmed,failed'],'reference'=>['nullable','string','max:190'],'note'=>['required','string','min:8','max:1000']]); $service->confirmDelivery($delivery,$d['decision'],$d['reference']??null,$d['note'],$request->user(),$request); return back()->with('success','Delivery confirmation recorded.'); }
    public function reviewAppeal(Request $request,string $appeal,InvestorPrivacyFulfilmentService $service):RedirectResponse
    { $d=$request->validate(['decision'=>['required','in:accepted,rejected'],'note'=>['required','string','min:8','max:1000']]); $service->reviewAppeal($appeal,$d['decision'],$d['note'],$request->user(),$request); return back()->with('success','Appeal review recorded.'); }
}
