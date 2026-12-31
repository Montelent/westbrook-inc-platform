<?php
namespace App\Http\Controllers;
use App\Services\InvestorOrganisationComplianceMonitoringService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
class InvestorOrganisationComplianceMonitoringController {
 public function index(Request $request,InvestorOrganisationComplianceMonitoringService $service):Response{return Inertia::render('Investor/ComplianceMonitoring',$service->dashboard($request->user()));}
 public function review(Request $request,string $exception,InvestorOrganisationComplianceMonitoringService $service):RedirectResponse{$data=$request->validate(['decision'=>['required','in:in_review,resolved,accepted'],'note'=>['required','string','min:8','max:500']]);$service->review($exception,$data['decision'],$data['note'],$request->user(),$request);return back()->with('success','Compliance exception review recorded.');}
}