<?php

namespace App\Http\Controllers;

use App\Services\InvestorOrganisationEvidenceDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Inertia\Inertia;
use Inertia\Response;

class InvestorOrganisationEvidenceDocumentController
{
    public function index(Request $request, InvestorOrganisationEvidenceDocumentService $service): Response
    {
        abort_unless($request->user()->can('investor.portal.access'),403);
        return Inertia::render('Investor/EvidenceDocuments',[
            ...$service->workspace($request->user()),
            'canUpload'=>$request->user()->can('investor.organisations.manage.own'),
            'canReview'=>$request->user()->can('investor.organisations.evidence.documents.review'),
        ]);
    }

    public function upload(Request $request,string $evidence,InvestorOrganisationEvidenceDocumentService $service): RedirectResponse
    {
        $data=$request->validate([
            'document'=>['required','file','max:10240','mimetypes:application/pdf,image/jpeg,image/png'],
        ]);
        $service->upload($evidence,$data['document'],$request->user(),$request);
        return back()->with('success','Document stored privately in quarantine. Automated scan result and independent release review are required before download.');
    }

    public function review(Request $request,string $document,InvestorOrganisationEvidenceDocumentService $service): RedirectResponse
    {
        $data=$request->validate([
            'decision'=>['required','in:clean,infected,review_required'],
            'scan_method'=>['nullable','string','max:100','required_if:decision,clean'],
            'scan_reference'=>['nullable','string','max:255','required_if:decision,clean'],
            'note'=>['required','string','min:8','max:500'],
        ]);
        $service->review($document,$data['decision'],$data['scan_method']??'', $data['scan_reference']??null,$data['note'],$request->user(),$request);
        return back()->with('success','Document scan review recorded.');
    }

    public function download(Request $request,string $document,InvestorOrganisationEvidenceDocumentService $service): StreamedResponse
    {
        return $service->download($document,$request->user(),$request);
    }
}
