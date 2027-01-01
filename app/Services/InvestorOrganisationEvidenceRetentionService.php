<?php

namespace App\Services;

use App\Models\InvestorOrganisationAccount;
use App\Models\InvestorOrganisationEvidence;
use App\Models\InvestorOrganisationEvidenceRetentionEvent;
use App\Models\InvestorOrganisationEvidenceRetentionPolicy;
use App\Models\InvestorOrganisationEvidenceRetentionRecord;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvestorOrganisationEvidenceRetentionService
{
    public function workspace(User $actor): array
    {
        $organisations = InvestorOrganisationAccount::query()
            ->where('status', 'approved')
            ->whereHas('memberships', fn ($q) => $q->where('user_id', $actor->id)->where('status', 'approved'))
            ->get(['id','uuid','organisation_code','legal_name']);
        $ids = $organisations->pluck('id');

        return [
            'organisations' => $organisations,
            'policies' => InvestorOrganisationEvidenceRetentionPolicy::with('organisation:id,organisation_code,legal_name')->whereIn('organisation_account_id', $ids)->latest()->get(),
            'unassignedEvidence' => InvestorOrganisationEvidence::with('organisation:id,uuid,organisation_code,legal_name')->where('status','accepted')->whereIn('organisation_account_id',$ids)->whereDoesntHave('retentionRecord')->latest()->limit(250)->get(),
            'records' => InvestorOrganisationEvidenceRetentionRecord::with([
                'organisation:id,organisation_code,legal_name',
                'evidence:id,uuid,evidence_type,description,status',
                'policy:id,policy_code,title,retention_days',
                'events.actor:id,name',
            ])->whereIn('organisation_account_id', $ids)->latest()->limit(250)->get(),
            'pendingPolicies' => $actor->can('investor.organisations.evidence.retention.review')
                ? InvestorOrganisationEvidenceRetentionPolicy::with('organisation:id,organisation_code,legal_name','creator:id,name')->where('status','in_review')->latest()->limit(100)->get() : [],
            'pendingDisposals' => $actor->can('investor.organisations.evidence.disposal.execute')
                ? InvestorOrganisationEvidenceRetentionRecord::with(['organisation:id,organisation_code,legal_name','evidence:id,uuid,evidence_type,description','policy:id,title'])
                    ->whereIn('lifecycle_status',['disposal_authorised'])->latest()->limit(100)->get() : [],
            'pendingActions' => $actor->can('investor.organisations.evidence.retention.review')
                ? InvestorOrganisationEvidenceRetentionRecord::with(['organisation:id,organisation_code,legal_name','evidence:id,uuid,evidence_type,description'])
                    ->whereIn('lifecycle_status',['archive_requested','disposal_requested','hold_requested','release_hold_requested'])->latest()->limit(100)->get() : [],
        ];
    }

    public function createPolicy(string $organisationUuid, array $data, User $actor, Request $request): InvestorOrganisationEvidenceRetentionPolicy
    {
        abort_unless($actor->status === 'active' && $actor->can('investor.organisations.manage.own'), 403);
        return DB::transaction(function () use ($organisationUuid,$data,$actor,$request) {
            $org = InvestorOrganisationAccount::where('uuid',$organisationUuid)->where('status','approved')->lockForUpdate()->firstOrFail();
            $this->assertAdministrator($org,$actor);
            $policy = InvestorOrganisationEvidenceRetentionPolicy::create([
                'uuid'=>(string) Str::uuid(),'organisation_account_id'=>$org->id,
                'policy_code'=>strtoupper(trim($data['policy_code'])),'title'=>trim($data['title']),
                'description'=>$data['description'] ?? null,'retention_days'=>$data['retention_days'],
                'effective_on'=>$data['effective_on'],'status'=>'in_review','created_by'=>$actor->id,
            ]);
            app(GovernanceAudit::class)->record($request,$actor->id,null,'investor.organisation.evidence.retention.policy.submitted','Evidence retention policy submitted for independent review.',null,['organisation_uuid'=>$org->uuid,'policy_uuid'=>$policy->uuid]);
            return $policy;
        });
    }

    public function reviewPolicy(string $uuid,string $decision,string $note,User $actor,Request $request): void
    {
        abort_unless($actor->status === 'active' && $actor->can('investor.organisations.evidence.retention.review'),403);
        DB::transaction(function () use ($uuid,$decision,$note,$actor,$request): void {
            $policy=InvestorOrganisationEvidenceRetentionPolicy::with('organisation')->where('uuid',$uuid)->lockForUpdate()->firstOrFail();
            abort_unless($policy->status==='in_review' && $policy->created_by!==$actor->id,409);
            abort_unless(! $policy->organisation->memberships()->where('user_id',$actor->id)->where('status','approved')->exists(),403);
            $policy->forceFill(['status'=>$decision,'reviewed_by'=>$actor->id,'reviewed_at'=>now(),'review_note'=>trim($note)])->save();
            app(GovernanceAudit::class)->record($request,$actor->id,$policy->created_by,'investor.organisation.evidence.retention.policy.'.$decision,'Evidence retention policy independently reviewed.',null,['policy_uuid'=>$policy->uuid,'note'=>trim($note)]);
        });
    }

    public function applyPolicy(string $evidenceUuid,string $policyUuid,User $actor,Request $request): InvestorOrganisationEvidenceRetentionRecord
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.manage.own'),403);
        return DB::transaction(function () use ($evidenceUuid,$policyUuid,$actor,$request) {
            $evidence=InvestorOrganisationEvidence::with('organisation')->where('uuid',$evidenceUuid)->lockForUpdate()->firstOrFail();
            $this->assertAdministrator($evidence->organisation,$actor);
            abort_unless($evidence->status==='accepted',409,'Only accepted evidence metadata can receive a retention schedule.');
            abort_unless(! InvestorOrganisationEvidenceRetentionRecord::where('organisation_evidence_id',$evidence->id)->exists(),409,'A retention record already exists.');
            $policy=InvestorOrganisationEvidenceRetentionPolicy::where('uuid',$policyUuid)->where('organisation_account_id',$evidence->organisation_account_id)->where('status','active')->whereDate('effective_on','<=',today())->firstOrFail();
            $record=InvestorOrganisationEvidenceRetentionRecord::create([
                'uuid'=>(string) Str::uuid(),'organisation_account_id'=>$evidence->organisation_account_id,
                'organisation_evidence_id'=>$evidence->id,'retention_policy_id'=>$policy->id,
                'retention_until'=>$evidence->created_at->copy()->addDays($policy->retention_days)->toDateString(),'created_by'=>$actor->id,
            ]);
            $this->event($record,'policy_applied',null,'retained','Approved retention policy applied to accepted evidence metadata.',$actor,['policy_uuid'=>$policy->uuid]);
            app(GovernanceAudit::class)->record($request,$actor->id,null,'investor.organisation.evidence.retention.applied','Evidence retention policy applied.',null,['evidence_uuid'=>$evidence->uuid,'retention_record_uuid'=>$record->uuid]);
            return $record;
        });
    }

    public function requestAction(string $uuid,string $action,string $note,User $actor,Request $request): void
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.manage.own'),403);
        DB::transaction(function () use ($uuid,$action,$note,$actor,$request): void {
            $record=InvestorOrganisationEvidenceRetentionRecord::with('organisation')->where('uuid',$uuid)->lockForUpdate()->firstOrFail();
            $this->assertAdministrator($record->organisation,$actor);
            $from=$record->lifecycle_status;
            $to=match($action) {
                'archive'=>'archive_requested','dispose'=>'disposal_requested',
                'place_hold'=>'hold_requested','release_hold'=>'release_hold_requested',
                default=>abort(422),
            };
            abort_unless($from==='retained' || ($action==='dispose' && $from==='archived'),409);
            if ($action==='dispose') abort_unless(! $record->legal_hold && $record->retention_until->lte(today()),409,'Disposal requires an expired retention period and no legal hold.');
            if ($action==='archive') abort_unless(! $record->legal_hold,409,'A legal hold prevents archival.');
            if ($action==='release_hold') abort_unless($record->legal_hold,409,'No legal hold is active.');
            $record->forceFill(['lifecycle_status'=>$to,'requested_by'=>$actor->id])->save();
            $this->event($record,$action.'_requested',$from,$to,$note,$actor);
            app(GovernanceAudit::class)->record($request,$actor->id,null,'investor.organisation.evidence.retention.'.$action.'.requested','Evidence lifecycle action submitted for independent review.',null,['retention_record_uuid'=>$record->uuid,'note'=>$note]);
        });
    }

    public function reviewAction(string $uuid,string $decision,string $note,User $actor,Request $request): void
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.evidence.retention.review'),403);
        DB::transaction(function () use ($uuid,$decision,$note,$actor,$request): void {
            $record=InvestorOrganisationEvidenceRetentionRecord::with('organisation')->where('uuid',$uuid)->lockForUpdate()->firstOrFail();
            $from=$record->lifecycle_status;
            abort_unless(in_array($from,['archive_requested','disposal_requested','hold_requested','release_hold_requested'],true),409);
            abort_unless($record->requested_by!==$actor->id && ! $record->organisation->memberships()->where('user_id',$actor->id)->where('status','approved')->exists(),403);
            $approved=$decision==='approve';
            $to=match($from) {
                'archive_requested'=>$approved?'archived':'retained',
                'disposal_requested'=>$approved?'disposal_authorised':'retained',
                'hold_requested'=>'retained',
                'release_hold_requested'=>'retained',
            };
            if ($approved && $from==='disposal_requested') abort_unless(! $record->legal_hold && $record->retention_until->lte(today()),409);
            $hold=$record->legal_hold;
            if ($approved && $from==='hold_requested') $hold=true;
            if ($approved && $from==='release_hold_requested') $hold=false;
            $record->forceFill(['lifecycle_status'=>$to,'legal_hold'=>$hold,'requested_by'=>null])->save();
            $this->event($record,$from.'_'.($approved?'approved':'rejected'),$from,$to,$note,$actor,['legal_hold'=>$hold]);
            app(GovernanceAudit::class)->record($request,$actor->id,null,'investor.organisation.evidence.retention.action.reviewed','Evidence lifecycle action independently reviewed.',null,['retention_record_uuid'=>$record->uuid,'decision'=>$decision,'note'=>$note]);
        });
    }

    private function assertAdministrator(InvestorOrganisationAccount $org,User $actor): void
    {
        abort_unless($org->status==='approved',409);
        $membership=$org->memberships()->where('user_id',$actor->id)->where('status','approved')->first();
        abort_unless($membership && in_array($membership->access_role,['owner','administrator'],true),403);
    }

    private function event(InvestorOrganisationEvidenceRetentionRecord $record,string $type,?string $from,?string $to,string $note,User $actor,array $metadata=[]): void
    {
        InvestorOrganisationEvidenceRetentionEvent::create([
            'uuid'=>(string) Str::uuid(),'retention_record_id'=>$record->id,'event_type'=>$type,
            'from_status'=>$from,'to_status'=>$to,'note'=>trim($note),'actor_id'=>$actor->id,
            'metadata'=>$metadata,'created_at'=>now(),
        ]);
    }
}
