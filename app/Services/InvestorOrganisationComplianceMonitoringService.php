<?php
namespace App\Services;
use App\Models\InvestorOrganisationComplianceException;
use App\Models\InvestorOrganisationComplianceExceptionReview;
use App\Models\InvestorOrganisationObligation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class InvestorOrganisationComplianceMonitoringService {
 public function dashboard(User $actor):array {
  abort_unless($actor->can('investor.portal.access'),403);$this->openOverdueExceptions();
  $base=InvestorOrganisationObligation::query()->whereHas('organisation.memberships',fn($q)=>$q->where('user_id',$actor->id)->where('status','approved'));
  $soon=max(1,(int)config('investor.compliance_due_soon_days',30));
  $items=(clone $base)->with(['organisation:id,uuid,organisation_code,legal_name','responsible:id,name'])->whereIn('status',['accepted','in_review','quarantined'])->orderBy('due_date')->limit(250)->get()->map(function($item)use($soon){$days=$item->due_date?now()->startOfDay()->diffInDays($item->due_date,false):null;$item->setAttribute('monitoring_status',$days===null?'no_due_date':($days<0?'overdue':($days<=$soon?'due_soon':'upcoming')));$item->setAttribute('days_until_due',$days);return $item;});
  $exceptions=InvestorOrganisationComplianceException::query()->with(['obligation:id,uuid,title,due_date','organisation:id,uuid,organisation_code','assignee:id,name'])->whereHas('organisation.memberships',fn($q)=>$q->where('user_id',$actor->id)->where('status','approved'))->latest()->limit(200)->get();
  return ['obligations'=>$items,'exceptions'=>$exceptions,'summary'=>['overdue'=>$items->where('monitoring_status','overdue')->count(),'due_soon'=>$items->where('monitoring_status','due_soon')->count(),'open_exceptions'=>$exceptions->whereIn('status',['open','in_review'])->count(),'unreviewed'=>$items->where('status','in_review')->count()],'canReview'=>$actor->can('investor.organisations.exceptions.review'),'soonDays'=>$soon];
 }
 private function openOverdueExceptions():void {
  $items=InvestorOrganisationObligation::query()->where('status','accepted')->whereNotNull('due_date')->whereDate('due_date','<',today())->with('organisation')->limit(500)->get();
  foreach($items as $item){$exists=InvestorOrganisationComplianceException::query()->where('obligation_id',$item->id)->where('exception_type','overdue')->whereIn('status',['open','in_review'])->exists();if($exists)continue;
   InvestorOrganisationComplianceException::create(['uuid'=>(string)Str::uuid(),'obligation_id'=>$item->id,'organisation_account_id'=>$item->organisation_account_id,'exception_type'=>'overdue','severity'=>'high','status'=>'open','summary'=>'Accepted obligation is past its recorded due date. Confirm the applicable requirement and record an independently reviewed resolution.','assigned_to'=>$item->responsible_user_id]);
  }
 }
 public function review(string $uuid,string $decision,string $note,User $actor,Request $request):InvestorOrganisationComplianceException {
  abort_unless($actor->status==='active'&&$actor->can('investor.organisations.exceptions.review'),403);abort_unless(in_array($decision,['in_review','resolved','accepted'],true)&&strlen(trim($note))>=8&&strlen($note)<=500,422);
  return DB::transaction(function()use($uuid,$decision,$note,$actor,$request){$e=InvestorOrganisationComplianceException::query()->with(['organisation','obligation'])->where('uuid',$uuid)->lockForUpdate()->firstOrFail();abort_unless(in_array($e->status,['open','in_review'],true),409);abort_unless(!$e->organisation->memberships()->where('user_id',$actor->id)->where('status','approved')->exists(),403);
   $e->forceFill(['status'=>$decision,'resolved_by'=>$actor->id,'resolved_at'=>now(),'resolution_note'=>trim($note)])->save();
   InvestorOrganisationComplianceExceptionReview::create(['uuid'=>(string)Str::uuid(),'exception_id'=>$e->id,'decision'=>$decision,'note'=>trim($note),'reviewed_by'=>$actor->id,'reviewed_at'=>now()]);
   app(GovernanceAudit::class)->record($request,$actor->id,$e->assigned_to,'investor.organisation.compliance.exception.'.$decision,'Institutional compliance exception reviewed.',null,['exception_uuid'=>$e->uuid,'obligation_uuid'=>$e->obligation->uuid,'note'=>trim($note)]);return $e;
  });
 }
}