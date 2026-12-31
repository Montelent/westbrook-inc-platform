<?php
namespace App\Http\Controllers;
use App\Services\InvestorOrganisationComplianceReportService;
use App\Services\GovernanceAudit;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
class InvestorOrganisationComplianceReportController
{
 public function index(Request $request,InvestorOrganisationComplianceReportService $service):Response
 {
  $data=$request->validate(['from'=>['nullable','date'],'to'=>['nullable','date','after_or_equal:from']]);
  return Inertia::render('Investor/ComplianceReports',$service->report($request->user(),$data['from']??null,$data['to']??null));
 }
 public function export(Request $request,InvestorOrganisationComplianceReportService $service,GovernanceAudit $audit):StreamedResponse
 {
  $data=$request->validate(['from'=>['required','date'],'to'=>['required','date','after_or_equal:from']]);
  abort_unless($request->user()->can('investor.organisations.compliance.reports.read'),403);
  $audit->record($request,$request->user()->id,null,'investor.organisation.compliance.report.exported','Institutional compliance report exported.',null,['from'=>$data['from'],'to'=>$data['to'],'format'=>'csv']);
  return $service->csv($request->user(),$data['from'],$data['to']);
 }
}
