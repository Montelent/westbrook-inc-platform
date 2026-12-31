<?php

namespace App\Services;

use App\Models\InvestorOrganisationAccount;
use App\Models\InvestorOrganisationEvidence;
use App\Models\InvestorOrganisationEvidenceReview;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvestorOrganisationEvidenceService
{
    private const TYPES = ['incorporation_certificate', 'registration_extract', 'registered_address', 'ownership_register', 'board_resolution', 'tax_registration', 'other'];

    public function submit(string $organisationUuid, array $data, User $actor, Request $request): InvestorOrganisationEvidence
    {
        abort_unless($actor->status === 'active' && $actor->can('investor.organisations.manage.own'), 403);

        return DB::transaction(function () use ($organisationUuid, $data, $actor, $request): InvestorOrganisationEvidence {
            $organisation = InvestorOrganisationAccount::query()->where('uuid', $organisationUuid)->lockForUpdate()->firstOrFail();
            abort_unless($organisation->status === 'approved', 409, 'Only approved organisation accounts can submit evidence.');
            $membership = $organisation->memberships()->where('user_id', $actor->id)->where('status', 'approved')->first();
            abort_unless($membership && in_array($membership->access_role, ['owner', 'administrator'], true), 403);
            abort_unless(in_array($data['evidence_type'], self::TYPES, true), 422);

            $evidence = InvestorOrganisationEvidence::create([
                'uuid' => (string) Str::uuid(),
                'organisation_account_id' => $organisation->id,
                'evidence_type' => $data['evidence_type'],
                'description' => trim($data['description']),
                'storage_reference' => $data['storage_reference'] ?? null,
                'content_sha256' => isset($data['content_sha256']) ? strtolower($data['content_sha256']) : null,
                'source_reference' => $data['source_reference'] ?? null,
                'issued_on' => $data['issued_on'] ?? null,
                'expires_on' => $data['expires_on'] ?? null,
                'status' => 'in_review',
                'submitted_by' => $actor->id,
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'investor.organisation.evidence.submitted', 'Institutional organisation evidence metadata submitted for independent review.', null, [
                'organisation_uuid' => $organisation->uuid,
                'evidence_uuid' => $evidence->uuid,
                'evidence_type' => $evidence->evidence_type,
                'content_sha256' => $evidence->content_sha256,
            ]);
            return $evidence;
        });
    }

    public function review(string $evidenceUuid, string $decision, string $note, User $actor, Request $request): InvestorOrganisationEvidence
    {
        abort_unless($actor->status === 'active' && $actor->can('investor.organisations.evidence.review'), 403);
        abort_unless(in_array($decision, ['accepted', 'quarantined', 'rejected'], true) && strlen(trim($note)) >= 8 && strlen($note) <= 500, 422);

        return DB::transaction(function () use ($evidenceUuid, $decision, $note, $actor, $request): InvestorOrganisationEvidence {
            $evidence = InvestorOrganisationEvidence::query()->with('organisation')->where('uuid', $evidenceUuid)->lockForUpdate()->firstOrFail();
            abort_unless($evidence->status === 'in_review' && $evidence->submitted_by !== $actor->id, 409);
            abort_unless(! $evidence->organisation->memberships()->where('user_id', $actor->id)->where('status', 'approved')->exists(), 403, 'An organisation member cannot independently review its evidence.');

            $evidence->forceFill([
                'status' => $decision,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_note' => trim($note),
            ])->save();

            $review = InvestorOrganisationEvidenceReview::create([
                'uuid' => (string) Str::uuid(),
                'organisation_evidence_id' => $evidence->id,
                'decision' => $decision,
                'note' => trim($note),
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, $evidence->submitted_by, 'investor.organisation.evidence.'.$decision, 'Institutional organisation evidence independently reviewed.', null, [
                'organisation_uuid' => $evidence->organisation->uuid,
                'evidence_uuid' => $evidence->uuid,
                'review_uuid' => $review->uuid,
                'note' => trim($note),
            ]);
            return $evidence;
        });
    }

    public function workspace(User $actor): array
    {
        return [
            'evidence' => InvestorOrganisationEvidence::query()
                ->with(['organisation:id,uuid,organisation_code,legal_name', 'submitter:id,name,email', 'reviewer:id,name'])
                ->whereHas('organisation.memberships', fn ($q) => $q->where('user_id', $actor->id)->where('status', 'approved'))
                ->latest()->limit(200)->get(),
            'pendingReviews' => $actor->can('investor.organisations.evidence.review')
                ? InvestorOrganisationEvidence::query()->with(['organisation:id,uuid,organisation_code,legal_name', 'submitter:id,name,email'])->where('status', 'in_review')->latest()->limit(200)->get()
                : [],
        ];
    }
}
