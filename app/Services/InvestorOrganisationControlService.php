<?php

namespace App\Services;

use App\Models\InvestorOrganisationAccount;
use App\Models\InvestorOrganisationControlParty;
use App\Models\InvestorOrganisationControlPartyReview;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvestorOrganisationControlService
{
    public function declare(string $organisationUuid, array $data, User $actor, Request $request): InvestorOrganisationControlParty
    {
        abort_unless($actor->status === 'active' && $actor->can('investor.organisations.manage.own'), 403);
        return DB::transaction(function () use ($organisationUuid, $data, $actor, $request): InvestorOrganisationControlParty {
            $organisation = InvestorOrganisationAccount::query()->where('uuid', $organisationUuid)->lockForUpdate()->firstOrFail();
            abort_unless($organisation->status === 'approved', 409);
            $membership = $organisation->memberships()->where('user_id', $actor->id)->where('status', 'approved')->first();
            abort_unless($membership && in_array($membership->access_role, ['owner','administrator'], true), 403);
            if (($data['party_type'] ?? '') === 'beneficial_owner') {
                abort_unless(isset($data['ownership_percentage']) && (float) $data['ownership_percentage'] > 0 && (float) $data['ownership_percentage'] <= 100, 422);
            }
            $evidence = null;
            if (! empty($data['supporting_evidence_uuid'])) {
                $evidence = $organisation->evidence()->where('uuid', $data['supporting_evidence_uuid'])->where('status', 'accepted')->firstOrFail();
            }
            $party = InvestorOrganisationControlParty::create([
                'uuid' => (string) Str::uuid(),
                'organisation_account_id' => $organisation->id,
                'party_type' => $data['party_type'],
                'legal_name' => trim($data['legal_name']),
                'identifier_reference' => $data['identifier_reference'] ?? null,
                'country_code' => isset($data['country_code']) ? strtoupper($data['country_code']) : null,
                'ownership_percentage' => $data['ownership_percentage'] ?? null,
                'control_basis' => $data['control_basis'] ?? null,
                'effective_from' => $data['effective_from'] ?? null,
                'effective_to' => $data['effective_to'] ?? null,
                'status' => 'in_review',
                'supporting_evidence_id' => $evidence?->id,
                'declared_by' => $actor->id,
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'investor.organisation.control.declared', 'Institutional ownership/control party declared for independent review.', null, [
                'organisation_uuid' => $organisation->uuid,
                'control_party_uuid' => $party->uuid,
                'party_type' => $party->party_type,
                'supporting_evidence_uuid' => $evidence?->uuid,
            ]);
            return $party;
        });
    }

    public function review(string $partyUuid, string $decision, string $note, User $actor, Request $request): InvestorOrganisationControlParty
    {
        abort_unless($actor->status === 'active' && $actor->can('investor.organisations.control.review'), 403);
        abort_unless(in_array($decision, ['accepted','quarantined','rejected'], true) && strlen(trim($note)) >= 8 && strlen($note) <= 500, 422);
        return DB::transaction(function () use ($partyUuid, $decision, $note, $actor, $request): InvestorOrganisationControlParty {
            $party = InvestorOrganisationControlParty::query()->with('organisation')->where('uuid', $partyUuid)->lockForUpdate()->firstOrFail();
            abort_unless($party->status === 'in_review' && $party->declared_by !== $actor->id, 409);
            abort_unless(! $party->organisation->memberships()->where('user_id', $actor->id)->where('status', 'approved')->exists(), 403);
            $party->forceFill(['status' => $decision, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => trim($note)])->save();
            $review = InvestorOrganisationControlPartyReview::create([
                'uuid' => (string) Str::uuid(),
                'control_party_id' => $party->id,
                'decision' => $decision,
                'note' => trim($note),
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, $party->declared_by, 'investor.organisation.control.'.$decision, 'Institutional ownership/control declaration independently reviewed.', null, [
                'organisation_uuid' => $party->organisation->uuid,
                'control_party_uuid' => $party->uuid,
                'review_uuid' => $review->uuid,
                'note' => trim($note),
            ]);
            return $party;
        });
    }

    public function workspace(User $actor): array
    {
        $query = InvestorOrganisationControlParty::query()->with(['organisation:id,uuid,organisation_code,legal_name','declarant:id,name','reviewer:id,name']);
        return [
            'declarations' => (clone $query)->whereHas('organisation.memberships', fn ($q) => $q->where('user_id', $actor->id)->where('status', 'approved'))->latest()->limit(200)->get(),
            'pendingReviews' => $actor->can('investor.organisations.control.review')
                ? (clone $query)->where('status', 'in_review')->latest()->limit(200)->get()
                : [],
        ];
    }
}
