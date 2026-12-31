<?php

namespace App\Http\Controllers;

use App\Services\InvestorOrganisationEvidenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvestorOrganisationEvidenceController
{
    public function index(Request $request, InvestorOrganisationEvidenceService $service): Response
    {
        abort_unless($request->user()->can('investor.portal.access'), 403);
        return Inertia::render('Investor/OrganisationEvidence', [
            ...$service->workspace($request->user()),
            'canSubmit' => $request->user()->can('investor.organisations.manage.own'),
            'canReview' => $request->user()->can('investor.organisations.evidence.review'),
        ]);
    }

    public function submit(Request $request, string $organisation, InvestorOrganisationEvidenceService $service): RedirectResponse
    {
        $data = $request->validate([
            'evidence_type' => ['required', 'in:incorporation_certificate,registration_extract,registered_address,ownership_register,board_resolution,tax_registration,other'],
            'description' => ['required', 'string', 'min:4', 'max:180'],
            'storage_reference' => ['nullable', 'string', 'max:500'],
            'content_sha256' => ['nullable', 'regex:/^[a-fA-F0-9]{64}$/'],
            'source_reference' => ['nullable', 'string', 'max:255'],
            'issued_on' => ['nullable', 'date'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:issued_on'],
        ]);
        $service->submit($organisation, $data, $request->user(), $request);
        return back()->with('success', 'Organisation evidence metadata submitted for independent review.');
    }

    public function review(Request $request, string $evidence, InvestorOrganisationEvidenceService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:accepted,quarantined,rejected'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $service->review($evidence, $data['decision'], $data['note'], $request->user(), $request);
        return back()->with('success', 'Organisation evidence review recorded.');
    }
}
