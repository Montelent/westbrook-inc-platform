<?php

namespace App\Services;

use App\Models\InvestorOrganisationAccount;
use App\Models\InvestorOrganisationConsentRecord;
use App\Models\InvestorOrganisationDataGovernanceEvent;
use App\Models\InvestorOrganisationProcessingActivity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvestorOrganisationDataGovernanceService
{
    public function workspace(User $actor): array
    {
        $ids=InvestorOrganisationAccount::query()->where('status','approved')
            ->whereHas('memberships',fn($q)=>$q->where('user_id',$actor->id)->where('status','approved'))->pluck('id');
        return [
            'organisations'=>InvestorOrganisationAccount::whereIn('id',$ids)->get(['uuid','organisation_code','legal_name']),
            'activities'=>InvestorOrganisationProcessingActivity::with(['organisation:id,organisation_code,legal_name','creator:id,name','reviewer:id,name'])->whereIn('organisation_account_id',$ids)->latest()->limit(200)->get(),
            'consents'=>InvestorOrganisationConsentRecord::with(['organisation:id,organisation_code,legal_name','activity:id,activity_name','recorder:id,name'])->whereIn('organisation_account_id',$ids)->latest()->limit(200)->get(),
            'pendingActivities'=>$actor->can('investor.organisations.data-governance.review')
                ? InvestorOrganisationProcessingActivity::with(['organisation:id,organisation_code,legal_name','creator:id,name'])->where('status','submitted')->latest()->limit(200)->get() : collect(),
        ];
    }

    public function createActivity(string $orgUuid,array $data,User $actor,Request $request): InvestorOrganisationProcessingActivity
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.manage.own'),403);
        return DB::transaction(function() use($orgUuid,$data,$actor,$request) {
            $org=InvestorOrganisationAccount::where('uuid',$orgUuid)->where('status','approved')->lockForUpdate()->firstOrFail();
            abort_unless($org->memberships()->where('user_id',$actor->id)->where('status','approved')->whereIn('access_role',['owner','administrator'])->exists(),403);
            $item=InvestorOrganisationProcessingActivity::create([
                'uuid'=>(string)Str::uuid(),'organisation_account_id'=>$org->id,'activity_name'=>trim($data['activity_name']),
                'purpose_description'=>trim($data['purpose_description']),'lawful_basis_reference'=>$data['lawful_basis_reference']??null,
                'data_categories'=>trim($data['data_categories']),'data_subject_categories'=>trim($data['data_subject_categories']),
                'classification'=>$data['classification'],'retention_reference'=>$data['retention_reference']??null,
                'recipient_categories'=>$data['recipient_categories']??null,'international_transfer_reference'=>$data['international_transfer_reference']??null,
                'status'=>'draft','created_by'=>$actor->id,
            ]);
            $this->event($org->id,'activity',$item->id,'created',null,'draft','Processing activity register entry created.',$actor);
            app(GovernanceAudit::class)->record($request,$actor->id,null,'investor.organisation.processing-activity.created','Institutional processing activity created.',null,['activity_uuid'=>$item->uuid]);
            return $item;
        });
    }

    public function submitActivity(string $uuid,User $actor,Request $request): void
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.manage.own'),403);
        DB::transaction(function() use($uuid,$actor,$request) {
            $item=InvestorOrganisationProcessingActivity::with('organisation')->where('uuid',$uuid)->lockForUpdate()->firstOrFail();
            abort_unless($item->created_by===$actor->id && $item->status==='draft',403);
            abort_unless($item->organisation->memberships()->where('user_id',$actor->id)->where('status','approved')->whereIn('access_role',['owner','administrator'])->exists(),403);
            $item->status='submitted'; $item->save();
            $this->event($item->organisation_account_id,'activity',$item->id,'submitted','draft','submitted','Processing activity submitted for independent review.',$actor);
            app(GovernanceAudit::class)->record($request,$actor->id,null,'investor.organisation.processing-activity.submitted','Processing activity submitted for review.',null,['activity_uuid'=>$item->uuid]);
        });
    }

    public function reviewActivity(string $uuid,string $decision,string $note,User $actor,Request $request): void
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.data-governance.review'),403);
        DB::transaction(function() use($uuid,$decision,$note,$actor,$request) {
            $item=InvestorOrganisationProcessingActivity::with('organisation')->where('uuid',$uuid)->lockForUpdate()->firstOrFail();
            abort_unless($item->status==='submitted' && $item->created_by!==$actor->id,409);
            abort_unless(! $item->organisation->memberships()->where('user_id',$actor->id)->where('status','approved')->exists(),403);
            $item->forceFill(['status'=>$decision,'reviewed_by'=>$actor->id,'reviewed_at'=>now(),'review_note'=>trim($note)])->save();
            $this->event($item->organisation_account_id,'activity',$item->id,'reviewed','submitted',$decision,$note,$actor);
            app(GovernanceAudit::class)->record($request,$actor->id,$item->created_by,'investor.organisation.processing-activity.reviewed','Processing activity independently reviewed.',null,['activity_uuid'=>$item->uuid,'decision'=>$decision]);
        });
    }

    public function recordConsent(string $orgUuid,array $data,User $actor,Request $request): InvestorOrganisationConsentRecord
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.manage.own'),403);
        return DB::transaction(function() use($orgUuid,$data,$actor,$request) {
            $org=InvestorOrganisationAccount::where('uuid',$orgUuid)->where('status','approved')->lockForUpdate()->firstOrFail();
            abort_unless($org->memberships()->where('user_id',$actor->id)->where('status','approved')->whereIn('access_role',['owner','administrator'])->exists(),403);
            if (!empty($data['processing_activity_uuid'])) {
                $activity=InvestorOrganisationProcessingActivity::where('uuid',$data['processing_activity_uuid'])->where('organisation_account_id',$org->id)->where('status','accepted')->firstOrFail();
            } else { $activity=null; }
            $item=InvestorOrganisationConsentRecord::create([
                'uuid'=>(string)Str::uuid(),'organisation_account_id'=>$org->id,'processing_activity_id'=>$activity?->id,
                'consent_subject_reference'=>trim($data['consent_subject_reference']),'purpose_reference'=>trim($data['purpose_reference']),
                'notice_version'=>trim($data['notice_version']),'consent_status'=>$data['consent_status'],
                'captured_at'=>$data['captured_at'],'capture_method'=>$data['capture_method'],
                'evidence_reference'=>$data['evidence_reference']??null,'recorded_by'=>$actor->id,
            ]);
            $this->event($org->id,'consent',$item->id,'recorded',null,$item->consent_status,'Consent evidence metadata recorded.',$actor);
            app(GovernanceAudit::class)->record($request,$actor->id,null,'investor.organisation.consent.recorded','Consent record metadata recorded.',null,['consent_uuid'=>$item->uuid,'status'=>$item->consent_status]);
            return $item;
        });
    }

    public function withdrawConsent(string $uuid,User $actor,Request $request): void
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.manage.own'),403);
        DB::transaction(function() use($uuid,$actor,$request) {
            $item=InvestorOrganisationConsentRecord::with('organisation')->where('uuid',$uuid)->lockForUpdate()->firstOrFail();
            abort_unless($item->consent_status==='granted',409);
            abort_unless($item->organisation->memberships()->where('user_id',$actor->id)->where('status','approved')->whereIn('access_role',['owner','administrator'])->exists(),403);
            $item->forceFill(['consent_status'=>'withdrawn','withdrawn_at'=>now()])->save();
            $this->event($item->organisation_account_id,'consent',$item->id,'withdrawn','granted','withdrawn','Consent withdrawal recorded.',$actor);
            app(GovernanceAudit::class)->record($request,$actor->id,null,'investor.organisation.consent.withdrawn','Consent withdrawal metadata recorded.',null,['consent_uuid'=>$item->uuid]);
        });
    }

    private function event(int $orgId,string $type,int $id,string $event,?string $from,?string $to,string $note,User $actor): void
    {
        InvestorOrganisationDataGovernanceEvent::create(['uuid'=>(string)Str::uuid(),'organisation_account_id'=>$orgId,'subject_type'=>$type,'subject_id'=>$id,'event_type'=>$event,'from_status'=>$from,'to_status'=>$to,'note'=>trim($note),'actor_id'=>$actor->id,'created_at'=>now()]);
    }
}
