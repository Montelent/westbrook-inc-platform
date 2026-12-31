<?php

namespace App\Services;

use App\Models\InvestorOrganisationAccount;
use App\Models\InvestorOrganisationControlParty;
use App\Models\InvestorOrganisationOwnershipChange;
use App\Models\InvestorOrganisationOwnershipChangeReview;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvestorOrganisationOwnershipChangeService
{
    public function submit(string $organisationUuid, array $data, User $actor, Request $request): InvestorOrganisationOwnershipChange
    {
        abort_unless($actor->status === 'active' && $actor->can('investor.organisations.manage.own'), 403);
        return DB::transaction(function () use ($organisationUuid, $data, $actor, $request): InvestorOrganisationOwnershipChange {
            $organisation = InvestorOrganisationAccount::query()->where('uuid', $organisationUuid)->lockForUpdate()->firstOrFail();
            abort_unless($organisation->status === 'approved', 409);
            $membership = $organisation->memberships()->where('user_id', $actor->id)->where('status', 'approved')->first();
            abort_unless($membership && in_array($membership->access_role, ['owner','administrator'], true), 403);
            foreach (['current_control_party_uuid' => 'current_control_party_id', 'proposed_control_party_uuid' => 'proposed_control_party_id'] as $input => $column) {
                if (! empty($data[$input])) {
                    $party = InvestorOrganisationControlParty::query()->where('uuid', $data[$input])->where('organisation_account_id', $organisation->id)->where('status', 'accepted')->firstOrFail();
                    $data[$column] = $party->id;
                }
            }
            $evidenceId = null;
            if (! empty($data['supporting_evidence_uuid'])) {
                $evidenceId = $organisation->evidence()->where('uuid', $data['supporting_evidence_uuid'])->where('status', 'accepted')->value('id');
                abort_unless($evidenceId, 422);
            }
            $change = InvestorOrganisationOwnershipChange::create([
                'uuid' => (string) Str::uuid(), 'organisation_account_id' => $organisation->id,
                'change_type' => $data['change_type'], 'change_summary' => trim($data['change_summary']),
                'reason' => trim($data['reason']), 'current_control_party_id' => $data['current_control_party_id'] ?? null,
                'proposed_control_party_id' => $data['proposed_control_party_id'] ?? null,
                'supporting_evidence_id' => $evidenceId, 'proposed_effective_date' => $data['proposed_effective_date'] ?? null,
                'status' => 'in_review', 'submitted_by' => $actor->id,
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'investor.organisation.ownership_change.submitted', 'Institutional ownership change request submitted for independent review.', null, ['organisation_uuid' => $organisation->uuid, 'change_uuid' => $change->uuid, 'change_type' => $change->change_type]);
            return $change;
        });
    }

    public function review(string $uuid, string $decision, string $note, User $actor, Request $request): InvestorOrganisationOwnershipChange
    {
        abort_unless($actor->status === 'active' && $actor->can('investor.organisations.changes.review'), 403);
        abort_unless(in_array($decision, ['accepted','quarantined','rejected'], true) && strlen(trim($note)) >= 8 && strlen($note) <= 500, 422);
        return DB::transaction(function () use ($uuid, $decision, $note, $actor, $request): InvestorOrganisationOwnershipChange {
            $change = InvestorOrganisationOwnershipChange::query()->with('organisation')->where('uuid', $uuid)->lockForUpdate()->firstOrFail();
            abort_unless($change->status === 'in_review' && $change->submitted_by !== $actor->id, 409);
            abort_unless(! $change->organisation->memberships()->where('user_id', $actor->id)->where('status', 'approved')->exists(), 403);
            $change->forceFill(['status' => $decision, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => trim($note)])->save();
            $review = InvestorOrganisationOwnershipChangeReview::create(['uuid' => (string) Str::uuid(), 'ownership_change_id' => $change->id, 'decision' => $decision, 'note' => trim($note), 'reviewed_by' => $actor->id, 'reviewed_at' => now()]);
            app(GovernanceAudit::class)->record($request, $actor->id, $change->submitted_by, 'investor.organisation.ownership_change.'.$decision, 'Institutional ownership change request independently reviewed.', null, ['organisation_uuid' => $change->organisation->uuid, 'change_uuid' => $change->uuid, 'review_uuid' => $review->uuid, 'note' => trim($note)]);
            return $change;
        });
    }

    public function workspace(User $actor): array
    {
        $query = InvestorOrganisationOwnershipChange::query()->with(['organisation:id,uuid,organisation_code,legal_name','submitter:id,name','reviewer:id,name','currentParty','proposedParty']);
        return [
            'changes' => (clone $query)->whereHas('organisation.memberships', fn ($q) => $q->where('user_id', $actor->id)->where('status', 'approved'))->latest()->limit(200)->get(),
            'pendingReviews' => $actor->can('investor.organisations.changes.review') ? (clone $query)->where('status','in_review')->latest()->limit(200)->get() : [],
        ];
    }
}
