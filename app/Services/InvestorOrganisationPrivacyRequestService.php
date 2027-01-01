<?php

namespace App\\Services;

use App\\Models\\InvestorOrganisationAccount;
use App\\Models\\InvestorOrganisationPrivacyRequest;
use App\\Models\\InvestorOrganisationPrivacyRequestEvent;
use App\\Models\\User;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Str;

class InvestorOrganisationPrivacyRequestService
{
    public function workspace(User $actor): array
    {
        $ids = InvestorOrganisationAccount::query()->where('status','approved')
            ->whereHas('memberships', fn ($q) => $q->where('user_id',$actor->id)->where('status','approved'))
            ->pluck('id');
        $requests = InvestorOrganisationPrivacyRequest::with(['organisation:id,organisation_code,legal_name','requester:id,name','reviewer:id,name','events.actor:id,name'])
            ->whereIn('organisation_account_id',$ids)->latest()->limit(200)->get();
        $pending = $actor->can('investor.organisations.privacy.requests.review')
            ? InvestorOrganisationPrivacyRequest::with(['organisation:id,organisation_code,legal_name','requester:id,name'])->where('status','submitted')->latest()->limit(200)->get()
            : collect();
        return ['requests'=>$requests,'pendingRequests'=>$pending,
            'organisations'=>InvestorOrganisationAccount::whereIn('id',$ids)->get(['uuid','organisation_code','legal_name'])];
    }

    public function submit(string $organisationUuid, array $data, User $actor, Request $request): InvestorOrganisationPrivacyRequest
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.manage.own'),403);
        return DB::transaction(function () use ($organisationUuid,$data,$actor,$request) {
            $org=InvestorOrganisationAccount::where('uuid',$organisationUuid)->where('status','approved')->lockForUpdate()->firstOrFail();
            $membership=$org->memberships()->where('user_id',$actor->id)->where('status','approved')->first();
            abort_unless($membership && in_array($membership->access_role,['owner','administrator'],true),403);
            $item=InvestorOrganisationPrivacyRequest::create([
                'uuid'=>(string) Str::uuid(),'organisation_account_id'=>$org->id,'requested_by'=>$actor->id,
                'request_type'=>$data['request_type'],'description'=>trim($data['description']),'status'=>'submitted',
            ]);
            $this->event($item,'submitted',null,'submitted',$data['description'],$actor);
            app(GovernanceAudit::class)->record($request,$actor->id,null,'investor.organisation.privacy.request.submitted','Institutional privacy request submitted.',null,['request_uuid'=>$item->uuid,'type'=>$item->request_type]);
            return $item;
        });
    }

    public function review(string $uuid,string $decision,string $note,User $actor,Request $request): void
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.privacy.requests.review'),403);
        DB::transaction(function () use ($uuid,$decision,$note,$actor,$request): void {
            $item=InvestorOrganisationPrivacyRequest::with('organisation')->where('uuid',$uuid)->lockForUpdate()->firstOrFail();
            abort_unless($item->status==='submitted' && $item->requested_by!==$actor->id,409);
            abort_unless(! $item->organisation->memberships()->where('user_id',$actor->id)->where('status','approved')->exists(),403);
            $item->forceFill(['status'=>$decision,'reviewed_by'=>$actor->id,'reviewed_at'=>now(),'review_note'=>trim($note)])->save();
            $this->event($item,'reviewed','submitted',$decision,$note,$actor);
            app(GovernanceAudit::class)->record($request,$actor->id,$item->requested_by,'investor.organisation.privacy.request.reviewed','Institutional privacy request independently reviewed.',null,['request_uuid'=>$item->uuid,'decision'=>$decision,'note'=>trim($note)]);
        });
    }

    private function event(InvestorOrganisationPrivacyRequest $item,string $type,?string $from,string $to,string $note,User $actor): void
    {
        InvestorOrganisationPrivacyRequestEvent::create(['uuid'=>(string) Str::uuid(),'privacy_request_id'=>$item->id,'event_type'=>$type,'from_status'=>$from,'to_status'=>$to,'note'=>trim($note),'actor_id'=>$actor->id,'created_at'=>now()]);
    }
}
