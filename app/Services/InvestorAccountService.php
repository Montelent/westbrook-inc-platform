<?php

namespace App\Services;

use App\Models\InvestorProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvestorAccountService
{
    public function createProfile(array $input, User $actor, Request $request): InvestorProfile
    {
        $this->authorize($actor, 'investor.profile.create.own');
        abort_unless($actor->hasRole('investor'), 403, 'Only investor accounts may create investor profiles.');
        $data = $this->validated($input);

        return DB::transaction(function () use ($data, $actor, $request): InvestorProfile {
            abort_unless(InvestorProfile::query()->where('user_id', $actor->id)->doesntExist(), 409, 'An investor profile already exists for this account.');
            $profile = InvestorProfile::create([
                ...$data,
                'uuid' => (string) Str::uuid(),
                'investor_code' => 'INV-'.Str::upper((string) Str::ulid()),
                'user_id' => $actor->id,
                'status' => 'draft',
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'investor.profile.created', 'Investor profile created as a draft.', null, [
                'profile_uuid' => $profile->uuid,
                'investor_code' => $profile->investor_code,
            ]);

            return $profile;
        });
    }

    public function updateDraft(string $uuid, array $input, string $note, User $actor, Request $request): InvestorProfile
    {
        $this->authorize($actor, 'investor.profile.create.own');
        abort_unless(strlen(trim($note)) >= 8, 422, 'An update note of at least 8 characters is required.');
        $data = $this->validated($input);

        return DB::transaction(function () use ($uuid, $data, $note, $actor, $request): InvestorProfile {
            $profile = InvestorProfile::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($profile->user_id === $actor->id && in_array($profile->status, ['draft', 'rejected'], true), 403, 'Only the owner may update a draft or rejected profile.');
            $wasRejected = $profile->status === 'rejected';
            $profile->forceFill([
                ...$data,
                'status' => $wasRejected ? 'draft' : $profile->status,
                'updated_by' => $actor->id,
                'update_note' => $note,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, $wasRejected ? 'investor.profile.revised' : 'investor.profile.draft_updated', 'Investor profile draft updated.', null, [
                'profile_uuid' => $profile->uuid,
                'update_note' => $note,
            ]);

            return $profile;
        });
    }

    public function submit(string $uuid, User $actor, Request $request): InvestorProfile
    {
        $this->authorize($actor, 'investor.profile.submit.own');

        return DB::transaction(function () use ($uuid, $actor, $request): InvestorProfile {
            $profile = InvestorProfile::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($profile->user_id === $actor->id && $profile->status === 'draft', 403, 'Only the owner may submit a draft profile.');
            $profile->forceFill(['status' => 'in_review', 'submitted_at' => now()])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'investor.profile.submitted', 'Investor profile submitted for independent management review.', null, [
                'profile_uuid' => $profile->uuid,
            ]);

            return $profile;
        });
    }

    public function review(string $uuid, string $decision, string $note, User $actor, Request $request): InvestorProfile
    {
        $this->authorize($actor, 'investor.profiles.review');
        abort_unless(in_array($decision, ['approve', 'reject'], true), 422);
        abort_unless(strlen(trim($note)) >= 8, 422, 'A review note of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $decision, $note, $actor, $request): InvestorProfile {
            $profile = InvestorProfile::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($profile->status === 'in_review', 409, 'Only profiles awaiting review can be reviewed.');
            abort_unless($profile->user_id !== $actor->id, 403, 'An investor cannot review their own profile.');
            $profile->forceFill([
                'status' => $decision === 'approve' ? 'approved' : 'rejected',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, $profile->user_id, 'investor.profile.'.$profile->status, 'Investor profile review recorded.', null, [
                'profile_uuid' => $profile->uuid,
                'investor_code' => $profile->investor_code,
                'review_note' => $note,
            ]);
            app(PlatformNotificationService::class)->send(
                $profile->user,
                'investor.profile.'.$profile->status,
                $profile->status === 'approved' ? 'Investor profile approved' : 'Investor profile requires changes',
                'Your investor profile '.$profile->investor_code.' was '.($profile->status === 'approved' ? 'approved.' : 'returned for revision.'),
                '/investor',
                'investor_profile',
                $profile->uuid,
            );

            return $profile;
        });
    }

    public function suspend(string $uuid, string $reason, User $actor, Request $request): InvestorProfile
    {
        $this->authorize($actor, 'investor.profiles.suspend');
        abort_unless(strlen(trim($reason)) >= 8, 422, 'A suspension reason of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $reason, $actor, $request): InvestorProfile {
            $profile = InvestorProfile::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($profile->status === 'approved', 409, 'Only an approved investor profile can be suspended.');
            abort_unless($profile->user_id !== $actor->id, 403, 'An investor cannot suspend their own profile.');
            $profile->forceFill([
                'status' => 'suspended',
                'suspended_by' => $actor->id,
                'suspended_at' => now(),
                'suspension_reason' => $reason,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, $profile->user_id, 'investor.profile.suspended', 'Investor profile suspended.', null, [
                'profile_uuid' => $profile->uuid,
                'reason' => $reason,
            ]);
            app(PlatformNotificationService::class)->send(
                $profile->user,
                'investor.profile.suspended',
                'Investor profile suspended',
                'Your investor profile '.$profile->investor_code.' has been suspended. Contact authorised management for clarification.',
                '/investor',
                'investor_profile',
                $profile->uuid,
            );

            return $profile;
        });
    }

    private function validated(array $input): array
    {
        $data = validator($input, [
            'investor_type' => ['required', 'in:individual,institutional'],
            'legal_name' => ['required', 'string', 'min:2', 'max:180'],
            'organisation_name' => ['nullable', 'string', 'max:180', 'required_if:investor_type,institutional'],
            'country_code' => ['required', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/'],
            'contact_phone' => ['required', 'string', 'min:7', 'max:32'],
        ])->validate();\n\n        $data['country_code'] = strtoupper($data['country_code']);\n\n        return $data;
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->status === 'active' && $actor->can($permission), 403);
    }
}
