<?php
namespace App\Services;
use App\Models\InvestorOrganisationComplianceException;
use App\Models\InvestorOrganisationObligation;
use App\Models\User;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;
class InvestorOrganisationComplianceReportService
{
 public function report(User $actor,?string $from=null,?string $to=null):array
 {
  abort_unless($actor->status==='active'&&$actor->can('investor.organisations.compliance.reports.read'),403);
  [$start,$end]=$this->range($from,$to);
  $membershipScope=fn($q)=>$q->where('user_id',$actor->id)->where('status','approved');
  $obligations=InvestorOrganisationObligation::query()->whereHas('organisation.memberships',$membershipScope)->whereBetween('created_at',[$start,$end->copy()->endOfDay()])->with(['organisation:id,uuid,organisation_code','responsible:id,name','submitter:id,name','reviewer:id,name','evidence:id,uuid,evidence_type,status'])->orderBy('due_date')->limit(5000)->get();
  $exceptions=InvestorOrganisationComplianceException::query()->whereHas('organisation.memberships',$membershipScope)->whereBetween('created_at',[$start,$end->copy()->endOfDay()])->with(['organisation:id,uuid,organisation_code','obligation:id,uuid,title','assignee:id,name','opener:id,name','resolver:id,name'])->withCount('reviews')->latest()->limit(5000)->get();
  return ['from'=>$start->toDateString(),'to'=>$end->toDateString(),'obligations'=>$obligations,'exceptions'=>$exceptions,'summary'=>['obligations'=>$obligations->count(),'accepted'=>$obligations->where('status','accepted')->count(),'pending_review'=>$obligations->where('status','in_review')->count(),'overdue_exceptions'=>$exceptions->where('exception_type','overdue')->count(),'open_exceptions'=>$exceptions->whereIn('status',['open','in_review'])->count(),'resolved_exceptions'=>$exceptions->whereIn('status',['resolved','accepted'])->count()]];
 }
 public function csv(User $actor,string $from,string $to):StreamedResponse
 {
  $data=$this->report($actor,$from,$to);$filename='westbrook-compliance-report-'.$data['from'].'-'.$data['to'].'.csv';
  return response()->streamDownload(function()use($data):void{
   $out=fopen('php://output','w');$this->writeCsvRow($out,['Record type','Organisation code','Record UUID','Related obligation','Type','Status','Severity','Title or summary','Jurisdiction','Due date','Responsible / assigned','Submitted / opened by','Reviewed / resolved by','Review count','Evidence reference','Created at','Resolved at']);
   foreach($data['obligations'] as $o)$this->writeCsvRow($out,['obligation',$o->organisation?->organisation_code,$o->uuid,'',$o->obligation_type,$o->status,'',$o->title,$o->jurisdiction,$o->due_date?->toDateString(),$o->responsible?->name,$o->submitter?->name,$o->reviewer?->name,'',$o->evidence?->uuid,$o->created_at?->toIso8601String(),'']);
   foreach($data['exceptions'] as $e)$this->writeCsvRow($out,['exception',$e->organisation?->organisation_code,$e->uuid,$e->obligation?->title,$e->exception_type,$e->status,$e->severity,$e->summary,'','','',$e->opener?->name,$e->resolver?->name,$e->reviews_count,'',$e->created_at?->toIso8601String(),$e->resolved_at?->toIso8601String()]);
   fclose($out);
  },$filename,['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'no-store, private']);
 }
 private function writeCsvRow($stream,array $values):void
 {
  $safe=array_map(function($value){if(!is_string($value))return $value;return preg_match('/^[\\s]*[=+@\\-]/u',$value)?"'".$value:$value;},$values);
  fputcsv($stream,$safe);
 }
 private function range(?string $from,?string $to):array
 {
  $start=$from?Carbon::parse($from)->startOfDay():now()->subDays(90)->startOfDay();$end=$to?Carbon::parse($to)->startOfDay():now()->startOfDay();
  abort_if($start->gt($end)||$start->diffInDays($end)>366,422,'Select a valid reporting period of no more than 367 calendar days.');
  return [$start,$end];
 }
}
