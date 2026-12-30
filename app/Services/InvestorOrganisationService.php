<?php

namespace App\Services;

use App\Models\InvestorOrganisationAccount;
use App\Models\InvestorOrganisationMembership;
use App\Models\InvestorOrganisationAccessReview;
use App\Models\InvestorProfile;
use App\Models\InvestmentPortfolio;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvestorOrganisationService
{
    public function create(User $actor, Request $request): InvestorOrganisationAccount
    {
        $this->authorize($actor, 'investor.organisations.manage.own');
        return DB::transaction(function () use ($actor, $request): InvestorOrganisationAccount {
            $profile = InvestorProfile::query()->where('user_id', $actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($profile->investor_type === 'institutional' && $profile->status === 'approved', 422, 'An approved institutional investor profile is required.');
            abort_unless(! InvestorOrganisationAccount::query()->where('primary_investor_profile_id', $profile->id)->exists(), 409, 'An organisation account already exists for this profile.');
            $account = InvestorOrganisationAccount::create([
                'uuid' => (string) Str::uuid(),
                'primary_investor_profile_id' => $profile->id,
                'organisation_code' => 'ORG-'.Str::upper((string) Str::ulid()),
                'legal_name' => $profile->organisation_name,
                'country_code' => $profile->country_code,
                'status' => 'in_review',
                'created_by' => $actor->id,
            ]);
            InvestorOrganisationMembership::create([
                'uuid' => (string) Str::uuid(),
                'organisation_account_id' => $account->id,
                'user_id' => $actor->id,
                'access_role' => 'owner',
                'status' => 'in_review',
                'requested_by' => $actor->id,
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'investor.organisation.created', 'Institutional organisation account submitted for independent review.', null, [
                'organisation_uuid' => $account->uuid, 'organisation_code' => $account->organisation_code,
            ]);
            return $account;
        });
    }

    public function requestMember(string $organisationUuid, string $email, string $role, User $actor, Request $request): InvestorOrganisationMembership
    {
        $this->authorize($actor, 'investor.organisations.manage.own');
        abort_unless(in_array($role, ['administrator','finance_contact','viewer'], true), 422);
        return DB::transaction(function () use ($organisationUuid, $email, $role, $actor, $request): InvestorOrganisationMembership {
            $account = InvestorOrganisationAccount::query()->where('uuid', $organisationUuid)->lockForUpdate()->firstOrFail();
            abort_unless($account->status === 'approved' && $account->primaryProfile()->where('status', 'approved')->exists(), 409, 'Only an organisation with an approved institutional profile can request additional members.');
            $actorMembership = $account->memberships()->where('user_id', $actor->id)->where('status', 'approved')->first();
            abort_unless($actorMembership && in_array($actorMembership->access_role, ['owner','administrator'], true), 403);
            $target = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($email))])->where('status', 'active')->firstOrFail();
            abort_unless($target->id !== $actor->id && $target->hasRole('investor'), 422, 'The invited person must have an active investor platform account.');
            abort_unless(! $account->memberships()->where('user_id', $target->id)->exists(), 409, 'This user already has a membership record for the organisation.');
            $membership = InvestorOrganisationMembership::create([
                'uuid' => (string) Str::uuid(),
                'organisation_account_id' => $account->id,
                'user_id' => $target->id,
                'access_role' => $role,
                'status' => 'in_review',
                'requested_by' => $actor->id,
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, $target->id, 'investor.organisation.membership.requested', 'Organisation membership requested for independent review.', null, [
                'organisation_uuid' => $account->uuid, 'membership_uuid' => $membership->uuid, 'access_role' => $role,
            ]);
            return $membership;
        });
    }

    public function reviewOrganisation(string $uuid, string $decision, string $note, User $actor, Request $request): InvestorOrganisationAccount
    {
        $this->authorize($actor, 'investor.organisations.review');
        abort_unless(in_array($decision, ['approve','reject'], true) && strlen(trim($note)) >= 8 && strlen($note) <= 500, 422);
        return DB::transaction(function () use ($uuid, $decision, $note, $actor, $request): InvestorOrganisationAccount {
            $account = InvestorOrganisationAccount::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($account->status === 'in_review' && $account->created_by !== $actor->id, 409);
            $account->forceFill(['status' => $decision === 'approve' ? 'approved' : 'rejected','reviewed_by' => $actor->id,'reviewed_at' => now(),'review_note' => trim($note)])->save();
            if ($decision === 'approve') {
                InvestmentPortfolio::query()->where('investor_profile_id', $account->primary_investor_profile_id)->whereNull('organisation_account_id')->update(['organisation_account_id' => $account->id]);
            }
            $owner = $account->memberships()->where('access_role', 'owner')->where('status', 'in_review')->lockForUpdate()->first();
            if ($owner) {
                $owner->forceFill(['status' => $decision === 'approve' ? 'approved' : 'rejected','reviewed_by' => $actor->id,'reviewed_at' => now(),'review_note' => trim($note)])->save();
            }
            app(GovernanceAudit::class)->record($request, $actor->id, $account->created_by, 'investor.organisation.'.$account->status, 'Institutional organisation account reviewed.', null, [
                'organisation_uuid' => $account->uuid, 'review_note' => trim($note),
            ]);
            return $account;
        });
    }

    public function reviewMembership(string $uuid, string $decision, string $note, User $actor, Request $request): InvestorOrganisationMembership
    {
        $this->authorize($actor, 'investor.organisations.review');
        abort_unless(in_array($decision, ['approve','reject'], true) && strlen(trim($note)) >= 8 && strlen($note) <= 500, 422);
        return DB::transaction(function () use ($uuid, $decision, $note, $actor, $request): InvestorOrganisationMembership {
            $membership = InvestorOrganisationMembership::query()->with('organisation')->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($membership->status === 'in_review' && $membership->organisation->status === 'approved' && $membership->organisation->primaryProfile()->where('status', 'approved')->exists(), 409);
            abort_unless($membership->requested_by !== $actor->id && $membership->user_id !== $actor->id, 403);
            $membership->forceFill(['status' => $decision === 'approve' ? 'approved' : 'rejected','reviewed_by' => $actor->id,'reviewed_at' => now(),'review_note' => trim($note)])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, $membership->user_id, 'investor.organisation.membership.'.$membership->status, 'Organisation membership independently reviewed.', null, [
                'organisation_uuid' => $membership->organisation->uuid, 'membership_uuid' => $membership->uuid, 'review_note' => trim($note),
            ]);
            return $membership;
        });
    }

    public function revokeMember(string $uuid, string $reason, User $actor, Request $request): InvestorOrganisationMembership
    {
        $this->authorize($actor, 'investor.organisations.manage.own');
        abort_unless(strlen(trim($reason)) >= 8 && strlen($reason) <= 500, 422);
        return DB::transaction(function () use ($uuid, $reason, $actor, $request): InvestorOrganisationMembership {
            $membership = InvestorOrganisationMembership::query()->with('organisation')->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            $actorMembership = $membership->organisation->memberships()->where('user_id', $actor->id)->where('status', 'approved')->first();
            abort_unless($actorMembership && in_array($actorMembership->access_role, ['owner','administrator'], true), 403);
            abort_unless($membership->status === 'approved' && $membership->access_role !== 'owner' && $membership->user_id !== $actor->id, 409);
            if ($actorMembership->access_role === 'administrator') {
                abort_unless(in_array($membership->access_role, ['finance_contact','viewer'], true), 403, 'Administrators cannot revoke another administrator.');
            }
            $membership->forceFill(['status' => 'revoked','revoked_by' => $actor->id,'revoked_at' => now(),'revocation_reason' => trim($reason)])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, $membership->user_id, 'investor.organisation.membership.revoked', 'Organisation membership access revoked.', null, [
                'organisation_uuid' => $membership->organisation->uuid, 'membership_uuid' => $membership->uuid, 'reason' => trim($reason),
            ]);
            return $membership;
        });
    }

    public function recertify(string $membershipUuid, string $decision, string $note, User $actor, Request $request): InvestorOrganisationAccessReview
    {
        $this->authorize($actor, 'investor.organisations.access-review');
        abort_unless(in_array($decision, ['retain','revoke'], true) && strlen(trim($note)) >= 8 && strlen($note) <= 500, 422);
        $cycle = now()->format('Y').(now()->month <= 6 ? '-H1' : '-H2');

        return DB::transaction(function () use ($membershipUuid, $decision, $note, $actor, $request, $cycle): InvestorOrganisationAccessReview {
            $membership = InvestorOrganisationMembership::query()->with('organisation')->lockForUpdate()->where('uuid', $membershipUuid)->firstOrFail();
            abort_unless($membership->status === 'approved' && $membership->organisation->status === 'approved'
                && $membership->organisation->primaryProfile()->where('status', 'approved')->exists(), 409, 'Only active approved memberships can be recertified.');
            abort_unless($decision !== 'revoke' || $membership->access_role !== 'owner', 409, 'The primary owner cannot be revoked until an ownership-transfer workflow is completed.');
            abort_unless(! $membership->organisation->memberships()->where('user_id', $actor->id)->where('status', 'approved')->exists(), 403, 'An organisation member cannot independently recertify their own organisation access.');
            abort_unless(! $membership->accessReviews()->where('cycle_key', $cycle)->exists(), 409, 'This membership has already been reviewed in the current access-review cycle.');

            $review = InvestorOrganisationAccessReview::create([
                'uuid' => (string) Str::uuid(),
                'organisation_membership_id' => $membership->id,
                'cycle_key' => $cycle,
                'decision' => $decision,
                'note' => trim($note),
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);
            if ($decision === 'revoke') {
                $membership->forceFill([
                    'status' => 'revoked',
                    'revoked_by' => $actor->id,
                    'revoked_at' => now(),
                    'revocation_reason' => trim($note),
                ])->save();
            }
            app(GovernanceAudit::class)->record($request, $actor->id, $membership->user_id, 'investor.organisation.access.'.$decision, 'Institutional organisation membership access recertified.', null, [
                'organisation_uuid' => $membership->organisation->uuid,
                'membership_uuid' => $membership->uuid,
                'access_review_uuid' => $review->uuid,
                'cycle_key' => $cycle,
                'decision' => $decision,
                'note' => trim($note),
            ]);
            return $review;
        });
    }

    public function workspace(User $actor): array
    {
        $memberships = InvestorOrganisationMembership::query()
            ->with(['organisation.primaryProfile:id,uuid,investor_code','organisation.memberships.user:id,name,email','user:id,name,email','reviewer:id,name'])
            ->where(function ($query) use ($actor): void {
                $query->where('user_id', $actor->id)->orWhereHas('organisation', fn ($org) => $org->where('created_by', $actor->id));
            })
            ->latest()->get();
        $cycle = now()->format('Y').(now()->month <= 6 ? '-H1' : '-H2');
        return [
            'memberships' => $memberships,
            'accessReviewCycle' => $cycle,
            'pendingAccessReviews' => $actor->can('investor.organisations.access-review')
                ? InvestorOrganisationMembership::query()->with(['organisation','user:id,name,email'])
                    ->where('status','approved')->whereHas('organisation', fn ($q) => $q->where('status','approved')->whereHas('primaryProfile', fn ($p) => $p->where('status','approved')))
                    ->whereDoesntHave('organisation.memberships', fn ($q) => $q->where('user_id', $actor->id)->where('status', 'approved'))
                    ->whereDoesntHave('accessReviews', fn ($q) => $q->where('cycle_key', $cycle))
                    ->latest()->limit(250)->get()
                : [],
            'pendingOrganisations' => $actor->can('investor.organisations.review')
                ? InvestorOrganisationAccount::query()->with(['primaryProfile','creator:id,name,email','memberships.user:id,name,email'])->where('status','in_review')->latest()->limit(100)->get()
                : [],
            'pendingMemberships' => $actor->can('investor.organisations.review')
                ? InvestorOrganisationMembership::query()->with(['organisation','user:id,name,email','requestedBy:id,name,email'])->where('status','in_review')->whereHas('organisation', fn ($q) => $q->where('status','approved'))->latest()->limit(100)->get()
                : [],
        ];
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->status === 'active' && $actor->can($permission), 403);
    }
}
