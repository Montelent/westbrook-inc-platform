<?php

namespace App\Http\Controllers;

use App\Services\InvestorOrganisationEvidenceRetentionReportService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class InvestorOrganisationEvidenceRetentionReportController
{
    public function index(Request $request, InvestorOrganisationEvidenceRetentionReportService $service): InertiaResponse
    {
        return Inertia::render('Investor/EvidenceRetentionReport', $service->workspace($request->user()));
    }

    public function export(Request $request, InvestorOrganisationEvidenceRetentionReportService $service): StreamedResponse
    {
        return $service->export($request->user());
    }
}
