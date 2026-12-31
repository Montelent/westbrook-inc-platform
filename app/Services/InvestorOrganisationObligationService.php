<?php

namespace App\Services;

use App\Models\InvestorOrganisationAccount;
use App\Models\InvestorOrganisationObligation;
use App\Models\InvestorOrganisationObligationReview;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvestorOrganisationObligationService
{
    public function submit(string $organisationUuid, array $data, User $actor, Request $request): InvestorOrganisationObligation
    {
        abort_unless($actor->status === 'active' && $actor->can('investor.organisations.manage.own'), 403);
        return DB::transaction(function () use ($organisationUuid, $data, $actor, $request): InvestorOrganisationObligation {
            $organisation = InvestorOrganisationAccount::query()->where('uuid', $organisationUuid)->lockForUpdate()->firstOrFail();
            abort_unless($organisation->status === 'approved', 409);
            $membership = $organisation->memberships()->where('user_id', $actor->id)->where('status', 'approved')->first();
            abort_unless($membership && in_array($membership->access_role, ['owner','administrator'], true), 403);
            $responsibleId = $data['responsible_user_id'] ?? null;
            if ($responsibleId) {
                abort_unless($organisation->memberships()->where('user_id', $responsibleId)->where('status', 'approved')->exists(), 422, 'Responsible user must be an approved organisation member.');
            }
            $evidenceId = null;
            if (! empty($data['supporting_evidence_uuid'])) {
                $evidenceId = $organisation->evidence()->where('uuid', $data['supporting_evidence_uuid'])->where('status', 'accepted')->value('id');
                abort_unless($evidenceId, 422);
            }
            $obligation = InvestorOrganisationObligation::create([
                'uuid' => (string) Str::uuid(), 'organisation_account_id' => $organisation->id,
                'obligation_type' => $data['obligation_type'], 'title' => trim($data['title']),
                'description' => trim($data['description']), 'jurisdiction' => trim($data['jurisdiction']),
                'authority_reference' => $data['authority_reference'] ?? null, 'due_date' => $data['due_date'] ?? null,
                'frequency' => $data['frequency'], 'responsible_user_id' => $responsibleId,
                'supporting_evidence_id' => $evidenceId, 'status' => 'in_review', 'submitted_by' => $actor->id,
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, $responsibleId, 'investor.organisation.obligation.submitted', 'Institutional obligation record submitted for independent review.', null, [
                'organisation_uuid' => $organisation->uuid, 'obligation_uuid' => $obligation->uuid,
                'obligation_type' => $obligation->obligation_type, 'due_date' => $obligation->due_date?->toDateString(),
            ]);
            return $obligation;
        });
    }

    public function review(string $uuid, string $decision, string $note, User $actor, Request $request): InvestorOrganisationObligation
    {
        abort_unless($actor->status === 'active' && $actor->can('investor.organisations.obligations.review'), 403);
        abort_unless(in_array($decision, ['accepted','quarantined','rejected'], true) && strlen(trim($note)) >= 8 && strlen($note) <= 500, 422);
        return DB::transaction(function () use ($uuid, $decision, $note, $actor, $request): InvestorOrganisationObligation {
            $obligation = InvestorOrganisationObligation::query()->with('organisation')->where('uuid', $uuid)->lockForUpdate()->firstOrFail();
            abort_unless($obligation->status === 'in_review' && $obligation->submitted_by !== $actor->id, 409);
            abort_unless(! $obligation->organisation->memberships()->where('user_id', $actor->id)->where('status', 'approved')->exists(), 403);
            $obligation->forceFill(['status' => $decision, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => trim($note)])->save();
            $review = InvestorOrganisationObligationReview::create([
                'uuid' => (string) Str::uuid(), 'obligation_id' => $obligation->id, 'decision' => $decision,
                'note' => trim($note), 'reviewed_by' => $actor->id, 'reviewed_at' => now(),
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, $obligation->submitted_by, 'investor.organisation.obligation.'.$decision, 'Institutional obligation record independently reviewed.', null, [
                'organisation_uuid' => $obligation->organisation->uuid, 'obligation_uuid' => $obligation->uuid,
                'review_uuid' => $review->uuid, 'note' => trim($note),
            ]);
            return $obligation;
        });
    }

    public function workspace(User $actor): array
    {
        $query = InvestorOrganisationObligation::query()->with(['organisation:id,uuid,organisation_code,legal_name','responsible:id,name','submitter:id,name','reviewer:id,name']);
        return [
            'obligations' => (clone $query)->whereHas('organisation.memberships', fn ($q) => $q->where('user_id', $actor->id)->where('status', 'approved'))->latest()->limit(200)->get(),
            'pendingReviews' => $actor->can('investor.organisations.obligations.review') ? (clone $query)->where('status','in_review')->latest()->limit(200)->get() : [],
        ];
    }
}
