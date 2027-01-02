<?php

namespace App\Services;

use App\Models\InvestorOrganisationAccount;
use App\Models\InvestorOrganisationPrivacyRequest;
use App\Models\InvestorPrivacyDisclosure;
use App\Models\InvestorPrivacyFulfilmentCase;
use App\Models\InvestorPrivacyFulfilmentEvent;
use App\Models\InvestorPrivacyFulfilmentTask;
use App\Models\InvestorPrivacyRequestAppeal;
use App\Models\InvestorPrivacyResponseDelivery;
use App\Models\InvestorPrivacyResponseDeliveryEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvestorPrivacyFulfilmentService
{
    public function workspace(User $actor): array
    {
        $orgIds=InvestorOrganisationAccount::where('status','approved')->whereHas('memberships',fn($q)=>$q->where('user_id',$actor->id)->where('status','approved'))->pluck('id');
        $query=InvestorPrivacyFulfilmentCase::with(['privacyRequest.organisation:id,organisation_code,legal_name','privacyRequest.requester:id,name','tasks','disclosures','events','responseDelivery'])->latest();
        if (! $actor->can('investor.organisations.privacy.fulfilment.manage')) {
            $query->whereHas('privacyRequest',fn($q)=>$q->whereIn('organisation_account_id',$orgIds));
        }
        return ['cases'=>$query->limit(200)->get(),
            'acceptedRequests'=>InvestorOrganisationPrivacyRequest::with('organisation:id,organisation_code,legal_name')->where('status','accepted')->when($actor->can('investor.organisations.privacy.fulfilment.manage'),fn($q)=>$q,fn($q)=>$q->whereIn('organisation_account_id',$orgIds))->whereDoesntHave('fulfilmentCase')->get(),
            'canManage'=>$actor->can('investor.organisations.privacy.fulfilment.manage'),
            'canApprove'=>$actor->can('investor.organisations.privacy.disclosures.approve'),
            'appeals'=>InvestorPrivacyRequestAppeal::with(['privacyRequest.organisation:id,organisation_code,legal_name'])->whereHas('privacyRequest',fn($q)=>$q->when(! $actor->can('investor.organisations.privacy.appeals.review'),fn($inner)=>$inner->whereIn('organisation_account_id',$orgIds)))->latest()->limit(200)->get(),
            'canManageAppeals'=>$actor->can('investor.organisations.privacy.appeals.review'),'canAppeal'=>$orgIds->isNotEmpty(),
            'canDispatch'=>$actor->can('investor.organisations.privacy.delivery.manage'),'canConfirmDelivery'=>$actor->can('investor.organisations.privacy.delivery.confirm')];
    }

    public function start(string $requestUuid,array $data,User $actor,Request $http): void
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.privacy.fulfilment.manage'),403);
        DB::transaction(function() use($requestUuid,$data,$actor,$http):void {
            $request=InvestorOrganisationPrivacyRequest::with('organisation')->where('uuid',$requestUuid)->lockForUpdate()->firstOrFail();
            abort_unless($request->status==='accepted',409);
            abort_unless(! $request->organisation->memberships()->where('user_id',$actor->id)->where('status','approved')->exists(),403);
            $case=InvestorPrivacyFulfilmentCase::create(['uuid'=>(string)Str::uuid(),'privacy_request_id'=>$request->id,'response_due_at'=>$data['response_due_at']??null,'fulfilment_status'=>'identity_pending']);
            $this->event($case,'case_opened',null,'identity_pending','Fulfilment case opened; response date is organisation-entered, not a statutory calculation.',$actor);
            app(GovernanceAudit::class)->record($http,$actor->id,$request->requested_by,'investor.privacy.fulfilment.opened','Privacy rights fulfilment case opened.',null,['case_uuid'=>$case->uuid]);
        });
    }

    public function verifyIdentity(string $uuid,string $decision,?string $reference,string $note,User $actor,Request $http):void
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.privacy.identity.review'),403);
        DB::transaction(function()use($uuid,$decision,$reference,$note,$actor,$http):void{
            $case=InvestorPrivacyFulfilmentCase::with('privacyRequest.organisation')->where('uuid',$uuid)->lockForUpdate()->firstOrFail();
            abort_unless($case->identity_status==='pending' && $case->privacyRequest->requested_by!==$actor->id,409);
            abort_unless(! $case->privacyRequest->organisation->memberships()->where('user_id',$actor->id)->where('status','approved')->exists(),403);
            $case->forceFill(['identity_status'=>$decision,'identity_evidence_reference'=>$reference,'identity_reviewed_by'=>$actor->id,'identity_reviewed_at'=>now(),'fulfilment_status'=>$decision==='verified'?'in_progress':'identity_rejected'])->save();
            $this->event($case,'identity_reviewed','identity_pending',$case->fulfilment_status,$note,$actor);
            app(GovernanceAudit::class)->record($http,$actor->id,$case->privacyRequest->requested_by,'investor.privacy.identity.reviewed','Privacy request identity evidence reviewed.',null,['case_uuid'=>$case->uuid,'decision'=>$decision]);
        });
    }

    public function addTask(string $uuid,array $data,User $actor,Request $http):void
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.privacy.fulfilment.manage'),403);
        $case=InvestorPrivacyFulfilmentCase::with('privacyRequest.organisation')->where('uuid',$uuid)->firstOrFail();
        abort_unless($case->fulfilment_status==='in_progress',409);
        abort_unless(! $case->privacyRequest->organisation->memberships()->where('user_id',$actor->id)->where('status','approved')->exists(),403);
        $task=InvestorPrivacyFulfilmentTask::create(['uuid'=>(string)Str::uuid(),'fulfilment_case_id'=>$case->id,'task_type'=>$data['task_type'],'data_source_reference'=>$data['data_source_reference']??null,'assigned_to'=>$data['assigned_to']??null,'due_at'=>$data['due_at']??null]);
        $this->event($case,'discovery_task_created','in_progress','in_progress','Discovery task '.$task->uuid.' created.',$actor);
        app(GovernanceAudit::class)->record($http,$actor->id,$case->privacyRequest->requested_by,'investor.privacy.task.created','Privacy discovery task created.',null,['task_uuid'=>$task->uuid]);
    }

    public function completeTask(string $uuid,string $note,User $actor,Request $http):void
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.privacy.fulfilment.manage'),403);
        DB::transaction(function()use($uuid,$note,$actor,$http):void{
            $task=InvestorPrivacyFulfilmentTask::with('case.privacyRequest.organisation')->where('uuid',$uuid)->lockForUpdate()->firstOrFail();
            abort_unless($task->status==='open',409);
            abort_unless(! $task->case->privacyRequest->organisation->memberships()->where('user_id',$actor->id)->where('status','approved')->exists(),403);
            $task->forceFill(['status'=>'completed','completion_note'=>$note,'completed_by'=>$actor->id,'completed_at'=>now()])->save();
            $this->event($task->case,'discovery_task_completed','in_progress','in_progress',$note,$actor);
            app(GovernanceAudit::class)->record($http,$actor->id,$task->case->privacyRequest->requested_by,'investor.privacy.task.completed','Privacy discovery task completed.',null,['task_uuid'=>$task->uuid]);
        });
    }

    public function createDisclosure(string $uuid,array $data,User $actor,Request $http):void
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.privacy.fulfilment.manage'),403);
        $case=InvestorPrivacyFulfilmentCase::with('privacyRequest.organisation')->where('uuid',$uuid)->firstOrFail();
        abort_unless($case->fulfilment_status==='in_progress' && ! $case->tasks()->where('status','!=','completed')->exists(),409);
        abort_unless(! $case->privacyRequest->organisation->memberships()->where('user_id',$actor->id)->where('status','approved')->exists(),403);
        $disclosure=InvestorPrivacyDisclosure::create(['uuid'=>(string)Str::uuid(),'fulfilment_case_id'=>$case->id,'artifact_reference'=>$data['artifact_reference'],'redaction_status'=>$data['redaction_status'],'redaction_evidence_reference'=>$data['redaction_evidence_reference']??null,'disclosure_method'=>$data['disclosure_method'],'note'=>$data['note']]);
        $case->forceFill(['fulfilment_status'=>'awaiting_approval'])->save();
        $this->event($case,'disclosure_submitted','in_progress','awaiting_approval','Disclosure artifact '.$disclosure->uuid.' submitted for independent approval.',$actor);
        app(GovernanceAudit::class)->record($http,$actor->id,$case->privacyRequest->requested_by,'investor.privacy.disclosure.submitted','Redacted disclosure submitted for approval.',null,['disclosure_uuid'=>$disclosure->uuid]);
    }

    public function approveDisclosure(string $uuid,string $decision,string $note,User $actor,Request $http):void
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.privacy.disclosures.approve'),403);
        DB::transaction(function()use($uuid,$decision,$note,$actor,$http):void{
            $item=InvestorPrivacyDisclosure::with('case.privacyRequest.organisation')->where('uuid',$uuid)->lockForUpdate()->firstOrFail();
            $case=$item->case;
            abort_unless($item->status==='pending_approval' && $case->privacyRequest->requested_by!==$actor->id,409);
            abort_unless(! $case->privacyRequest->organisation->memberships()->where('user_id',$actor->id)->where('status','approved')->exists(),403);
            abort_unless($item->redaction_status==='completed' && filled($item->redaction_evidence_reference),422);
            $item->forceFill(['status'=>$decision,'approved_by'=>$actor->id,'approved_at'=>now(),'note'=>trim($item->note).' | Review: '.trim($note)])->save();
            $case->forceFill(['fulfilment_status'=>$decision==='approved'?'delivery_pending':'in_progress','completed_at'=>null])->save();
            $this->event($case,'disclosure_'.$decision,'awaiting_approval',$case->fulfilment_status,$note,$actor);
            app(GovernanceAudit::class)->record($http,$actor->id,$case->privacyRequest->requested_by,'investor.privacy.disclosure.reviewed','Disclosure independently reviewed.',null,['disclosure_uuid'=>$item->uuid,'decision'=>$decision]);
        });
    }

    public function appeal(string $requestUuid,string $reason,User $actor,Request $http):void
    {
        $request=InvestorOrganisationPrivacyRequest::with('organisation')->where('uuid',$requestUuid)->firstOrFail();
        $member=$request->organisation->memberships()->where('user_id',$actor->id)->where('status','approved')->whereIn('access_role',['owner','administrator'])->exists();
        abort_unless($actor->status==='active' && $member && in_array($request->status,['rejected','information_required'],true),403);
        InvestorPrivacyRequestAppeal::create(['uuid'=>(string)Str::uuid(),'privacy_request_id'=>$request->id,'submitted_by'=>$actor->id,'reason'=>$reason]);
        app(GovernanceAudit::class)->record($http,$actor->id,$request->requested_by,'investor.privacy.appeal.submitted','Privacy request appeal submitted.',null,['request_uuid'=>$request->uuid]);
    }

    public function reviewAppeal(string $uuid,string $decision,string $note,User $actor,Request $http):void
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.privacy.appeals.review'),403);
        DB::transaction(function()use($uuid,$decision,$note,$actor,$http):void{
            $appeal=InvestorPrivacyRequestAppeal::with('privacyRequest.organisation')->where('uuid',$uuid)->lockForUpdate()->firstOrFail();
            abort_unless($appeal->status==='submitted' && $appeal->submitted_by!==$actor->id,409);
            abort_unless(! $appeal->privacyRequest->organisation->memberships()->where('user_id',$actor->id)->where('status','approved')->exists(),403);
            $appeal->forceFill(['status'=>$decision,'reviewed_by'=>$actor->id,'reviewed_at'=>now(),'review_note'=>trim($note)])->save();
            app(GovernanceAudit::class)->record($http,$actor->id,$appeal->submitted_by,'investor.privacy.appeal.reviewed','Privacy request appeal independently reviewed.',null,['appeal_uuid'=>$appeal->uuid,'decision'=>$decision]);
        });
    }

    public function dispatchResponse(string $caseUuid,array $data,User $actor,Request $http):void
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.privacy.delivery.manage'),403);
        DB::transaction(function()use($caseUuid,$data,$actor,$http):void{
            $case=InvestorPrivacyFulfilmentCase::with(['privacyRequest.organisation','disclosures'])->where('uuid',$caseUuid)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($case->fulfilment_status,['delivery_pending','delivery_exception'],true),409);
            abort_unless(! $case->privacyRequest->organisation->memberships()->where('user_id',$actor->id)->where('status','approved')->exists(),403);
            $disclosure=$case->disclosures()->where('status','approved')->latest()->firstOrFail();
            $delivery=$case->responseDelivery;
            if ($delivery) {
                abort_unless($delivery->status==='failed',409);
                $delivery->forceFill(['delivery_method'=>$data['delivery_method'],'recipient_reference'=>$data['recipient_reference'],'dispatch_reference'=>$data['dispatch_reference'],'dispatched_by'=>$actor->id,'dispatched_at'=>now(),'status'=>'awaiting_confirmation','confirmation_reference'=>null,'confirmed_by'=>null,'confirmed_at'=>null,'confirmation_note'=>null])->save();
            } else {
                $delivery=InvestorPrivacyResponseDelivery::create([
                    'uuid'=>(string)Str::uuid(),'fulfilment_case_id'=>$case->id,'disclosure_id'=>$disclosure->id,
                    'delivery_method'=>$data['delivery_method'],'recipient_reference'=>$data['recipient_reference'],
                    'dispatch_reference'=>$data['dispatch_reference'],'dispatched_by'=>$actor->id,'dispatched_at'=>now(),
                    'status'=>'awaiting_confirmation',
                ]);
            }
            $case->forceFill(['fulfilment_status'=>'awaiting_delivery_confirmation'])->save();
            $this->deliveryEvent($delivery,'response_dispatched',null,'awaiting_confirmation',$data['note'],$actor);
            app(GovernanceAudit::class)->record($http,$actor->id,$case->privacyRequest->requested_by,'investor.privacy.response.dispatched','Privacy response dispatch recorded.',null,['delivery_uuid'=>$delivery->uuid,'method'=>$delivery->delivery_method]);
        });
    }

    public function confirmDelivery(string $deliveryUuid,string $decision,?string $reference,string $note,User $actor,Request $http):void
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.privacy.delivery.confirm'),403);
        DB::transaction(function()use($deliveryUuid,$decision,$reference,$note,$actor,$http):void{
            $delivery=InvestorPrivacyResponseDelivery::with('fulfilmentCase.privacyRequest.organisation')->where('uuid',$deliveryUuid)->lockForUpdate()->firstOrFail();
            $case=$delivery->fulfilmentCase;
            abort_unless($delivery->status==='awaiting_confirmation' && $delivery->dispatched_by!==$actor->id && $case->privacyRequest->requested_by!==$actor->id,409);
            abort_unless(! $case->privacyRequest->organisation->memberships()->where('user_id',$actor->id)->where('status','approved')->exists(),403);
            if($decision==='confirmed'){abort_unless(filled($reference),422);}
            $delivery->forceFill(['status'=>$decision,'confirmation_reference'=>$reference,'confirmed_by'=>$actor->id,'confirmed_at'=>now(),'confirmation_note'=>trim($note)])->save();
            $case->forceFill(['fulfilment_status'=>$decision==='confirmed'?'completed':'delivery_exception','completed_at'=>$decision==='confirmed'?now():null])->save();
            $this->deliveryEvent($delivery,'delivery_'.$decision,'awaiting_confirmation',$decision,$note,$actor);
            app(GovernanceAudit::class)->record($http,$actor->id,$case->privacyRequest->requested_by,'investor.privacy.delivery.reviewed','Privacy response delivery confirmation reviewed.',null,['delivery_uuid'=>$delivery->uuid,'decision'=>$decision]);
        });
    }

    private function deliveryEvent(InvestorPrivacyResponseDelivery $delivery,string $type,?string $from,?string $to,string $note,User $actor):void
    {
        InvestorPrivacyResponseDeliveryEvent::create(['uuid'=>(string)Str::uuid(),'delivery_id'=>$delivery->id,'event_type'=>$type,'from_status'=>$from,'to_status'=>$to,'note'=>trim($note),'actor_id'=>$actor->id,'created_at'=>now()]);
    }

    private function event(InvestorPrivacyFulfilmentCase $case,string $type,?string $from,?string $to,string $note,User $actor):void
    {
        InvestorPrivacyFulfilmentEvent::create(['uuid'=>(string)Str::uuid(),'fulfilment_case_id'=>$case->id,'event_type'=>$type,'from_status'=>$from,'to_status'=>$to,'note'=>trim($note),'actor_id'=>$actor->id,'created_at'=>now()]);
    }
}
