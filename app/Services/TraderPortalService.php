<?php

namespace App\Services;

use App\Models\TraderMandateAssignment;
use App\Models\TraderProfile;
use App\Models\TradingMandate;
use App\Models\InvestmentPortfolio;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TraderPortalService
{
    public function createProfile(array $input, User $actor, Request $request): TraderProfile
    {
        $this->authorize($actor, 'trading.profile.create.own');
        abort_unless($actor->hasRole('trader'), 403, 'Only users with the trader role may create a trader profile.');
        abort_unless($actor->status === 'active', 403, 'Only active accounts may create a trader profile.');

        $data = validator($input, [
            'specialization' => ['required', 'string', 'min:3', 'max:120'],
            'experience_summary' => ['required', 'string', 'min:8', 'max:1000'],
            'strategy_description' => ['required', 'string', 'min:8', 'max:1000'],
        ])->validate();

        return DB::transaction(function () use ($data, $actor, $request): TraderProfile {
            abort_unless(TraderProfile::query()->where('user_id', $actor->id)->doesntExist(), 409, 'A trader profile already exists for this account.');
            $profile = TraderProfile::create([
                ...$data,
                'uuid' => (string) Str::uuid(),
                'trader_code' => 'TRD-'.Str::upper((string) Str::ulid()),
                'user_id' => $actor->id,
                'status' => 'draft',
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trader.profile.created', 'Trader profile created as a draft.', null, [
                'profile_uuid' => $profile->uuid,
                'trader_code' => $profile->trader_code,
            ]);

            return $profile;
        });
    }

    public function reviseRejectedProfile(string $uuid, array $input, string $note, User $actor, Request $request): TraderProfile
    {
        $this->authorize($actor, 'trading.profile.create.own');
        $data = validator($input, [
            'specialization' => ['required', 'string', 'min:3', 'max:120'],
            'experience_summary' => ['required', 'string', 'min:8', 'max:1000'],
            'strategy_description' => ['required', 'string', 'min:8', 'max:1000'],
        ])->validate();
        abort_unless(strlen(trim($note)) >= 8, 422, 'A revision note of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $data, $note, $actor, $request): TraderProfile {
            $profile = TraderProfile::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($profile->user_id === $actor->id && $profile->status === 'rejected', 403, 'Only the owner may revise their rejected profile.');
            $profile->forceFill([
                ...$data,
                'status' => 'draft',
                'updated_by' => $actor->id,
                'update_note' => $note,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trader.profile.revised', 'Rejected trader profile revised for resubmission.', null, [
                'profile_uuid' => $profile->uuid,
                'revision_note' => $note,
            ]);

            return $profile;
        });
    }

    public function updateDraftProfile(string $uuid, array $input, string $note, User $actor, Request $request): TraderProfile
    {
        $this->authorize($actor, 'trading.profile.create.own');
        $data = validator($input, [
            'specialization' => ['required', 'string', 'min:3', 'max:120'],
            'experience_summary' => ['required', 'string', 'min:8', 'max:1000'],
            'strategy_description' => ['required', 'string', 'min:8', 'max:1000'],
        ])->validate();
        abort_unless(strlen(trim($note)) >= 8, 422, 'A draft update note of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $data, $note, $actor, $request): TraderProfile {
            $profile = TraderProfile::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($profile->user_id === $actor->id && $profile->status === 'draft', 403, 'Only the owner may update their draft profile.');
            $profile->forceFill([...$data, 'updated_by' => $actor->id, 'update_note' => $note])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trader.profile.draft_updated', 'Trader profile draft updated.', null, [
                'profile_uuid' => $profile->uuid,
                'update_note' => $note,
            ]);

            return $profile;
        });
    }

    public function submitProfile(string $uuid, User $actor, Request $request): TraderProfile
    {
        $this->authorize($actor, 'trading.profile.submit.own');

        return DB::transaction(function () use ($uuid, $actor, $request): TraderProfile {
            $profile = TraderProfile::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($profile->user_id === $actor->id && $profile->status === 'draft', 403, 'Only the profile owner may submit their draft.');
            $profile->forceFill(['status' => 'in_review', 'submitted_at' => now()])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trader.profile.submitted', 'Trader profile submitted for independent review.', null, ['profile_uuid' => $profile->uuid]);

            return $profile;
        });
    }

    public function reviewProfile(string $uuid, string $decision, string $note, User $actor, Request $request): TraderProfile
    {
        $this->authorize($actor, 'trading.profiles.review');
        abort_unless(in_array($decision, ['approve', 'reject'], true), 422);
        abort_unless(strlen(trim($note)) >= 8, 422, 'A review note of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $decision, $note, $actor, $request): TraderProfile {
            $profile = TraderProfile::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($profile->status === 'in_review', 409, 'Only profiles awaiting review can be reviewed.');
            abort_unless($profile->user_id !== $actor->id, 403, 'A trader cannot approve their own profile.');
            $profile->forceFill([
                'status' => $decision === 'approve' ? 'approved' : 'rejected',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trader.profile.'.$profile->status, 'Independent trader profile review recorded.', null, [
                'profile_uuid' => $profile->uuid,
                'trader_code' => $profile->trader_code,
                'review_note' => $note,
            ]);
            $trader = User::query()->find($profile->user_id);
            if ($trader) {
                app(PlatformNotificationService::class)->send(
                    $trader, 'trader.profile.'.$profile->status,
                    $profile->status === 'approved' ? 'Trader profile approved' : 'Trader profile requires changes',
                    'Your trader profile '.$profile->trader_code.' was marked '.str_replace('_', ' ', $profile->status).'.',
                    '/trading', 'trader_profile', $profile->uuid,
                );
            }

            return $profile;
        });
    }

    public function suspendProfile(string $uuid, string $reason, User $actor, Request $request): TraderProfile
    {
        $this->authorize($actor, 'trading.profiles.suspend');
        abort_unless(strlen(trim($reason)) >= 8, 422, 'A suspension reason of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $reason, $actor, $request): TraderProfile {
            $profile = TraderProfile::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($profile->status === 'approved', 409, 'Only an approved trader profile can be suspended.');
            abort_unless($profile->user_id !== $actor->id, 403, 'A trader cannot suspend their own profile.');
            $profile->forceFill([
                'status' => 'suspended',
                'suspended_by' => $actor->id,
                'suspended_at' => now(),
                'suspension_reason' => $reason,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trader.profile.suspended', 'Trader profile suspended; trader portal access to assigned mandates is disabled.', null, [
                'profile_uuid' => $profile->uuid,
                'reason' => $reason,
            ]);
            $trader = User::query()->find($profile->user_id);
            if ($trader) {
                app(PlatformNotificationService::class)->send(
                    $trader, 'trader.profile.suspended', 'Trader profile suspended',
                    'Your trader profile '.$profile->trader_code.' has been suspended. Contact authorised management for clarification.',
                    '/trading', 'trader_profile', $profile->uuid,
                );
            }

            return $profile;
        });
    }

    public function createMandate(array $input, User $actor, Request $request): TradingMandate
    {
        $this->authorize($actor, 'trading.mandates.manage');
        $input['mandate_code'] = strtoupper((string) ($input['mandate_code'] ?? ''));
        $data = validator($input, [
            'mandate_code' => ['required', 'string', 'max:80', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', 'unique:trading_mandates,mandate_code'],
            'name' => ['required', 'string', 'min:3', 'max:160'],
            'description' => ['required', 'string', 'min:8', 'max:1000'],
            'strategy_reference' => ['nullable', 'string', 'max:160'],
            'permitted_instruments' => ['required', 'array', 'min:1', 'max:50'],
            'permitted_instruments.*' => ['required', 'string', 'min:1', 'max:40'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ])->validate();

        return DB::transaction(function () use ($data, $actor, $request): TradingMandate {
            $mandate = TradingMandate::create([
                ...$data,
                'uuid' => (string) Str::uuid(),
                'status' => 'draft',
                'created_by' => $actor->id,
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.mandate.created', 'Trading mandate created as a draft.', null, [
                'mandate_uuid' => $mandate->uuid,
                'mandate_code' => $mandate->mandate_code,
                'permitted_instruments' => $mandate->permitted_instruments,
            ]);

            return $mandate;
        });
    }

    public function updateDraftMandate(string $uuid, array $input, string $note, User $actor, Request $request): TradingMandate
    {
        $this->authorize($actor, 'trading.mandates.manage');
        $data = validator($input, [
            'name' => ['required', 'string', 'min:3', 'max:160'],
            'description' => ['required', 'string', 'min:8', 'max:1000'],
            'strategy_reference' => ['nullable', 'string', 'max:160'],
            'permitted_instruments' => ['required', 'array', 'min:1', 'max:50'],
            'permitted_instruments.*' => ['required', 'string', 'min:1', 'max:40'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ])->validate();
        abort_unless(strlen(trim($note)) >= 8, 422, 'A draft update note of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $data, $note, $actor, $request): TradingMandate {
            $mandate = TradingMandate::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($mandate->created_by === $actor->id && $mandate->status === 'draft', 403, 'Only the mandate maker may update their draft.');
            $mandate->forceFill([...$data, 'updated_by' => $actor->id, 'update_note' => $note])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.mandate.draft_updated', 'Trading mandate draft updated.', null, [
                'mandate_uuid' => $mandate->uuid,
                'update_note' => $note,
            ]);

            return $mandate;
        });
    }

    public function submitMandate(string $uuid, User $actor, Request $request): TradingMandate
    {
        $this->authorize($actor, 'trading.mandates.manage');

        return DB::transaction(function () use ($uuid, $actor, $request): TradingMandate {
            $mandate = TradingMandate::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($mandate->created_by === $actor->id && $mandate->status === 'draft', 403, 'Only the mandate maker may submit their draft.');
            $mandate->forceFill(['status' => 'in_review', 'submitted_at' => now()])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.mandate.submitted', 'Trading mandate submitted for independent approval.', null, ['mandate_uuid' => $mandate->uuid]);

            return $mandate;
        });
    }

    public function reviewMandate(string $uuid, string $decision, string $note, User $actor, Request $request): TradingMandate
    {
        $this->authorize($actor, 'trading.mandates.review');
        abort_unless(in_array($decision, ['approve', 'reject'], true), 422);
        abort_unless(strlen(trim($note)) >= 8, 422, 'A review note of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $decision, $note, $actor, $request): TradingMandate {
            $mandate = TradingMandate::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($mandate->status === 'in_review', 409, 'Only mandates awaiting review can be reviewed.');
            abort_unless($mandate->created_by !== $actor->id, 403, 'The mandate maker cannot approve their own mandate.');
            $mandate->forceFill([
                'status' => $decision === 'approve' ? 'approved' : 'rejected',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.mandate.'.$mandate->status, 'Independent mandate review recorded.', null, [
                'mandate_uuid' => $mandate->uuid,
                'mandate_code' => $mandate->mandate_code,
                'review_note' => $note,
            ]);
            $maker = User::query()->find($mandate->created_by);
            if ($maker) {
                app(PlatformNotificationService::class)->send(
                    $maker, 'trading.mandate.'.$mandate->status,
                    $mandate->status === 'approved' ? 'Trading mandate approved' : 'Trading mandate rejected',
                    'Mandate '.$mandate->mandate_code.' was marked '.str_replace('_', ' ', $mandate->status).'.',
                    '/trading', 'trading_mandate', $mandate->uuid,
                );
            }

            return $mandate;
        });
    }

    public function retireMandate(string $uuid, string $reason, User $actor, Request $request): TradingMandate
    {
        $this->authorize($actor, 'trading.mandates.manage');
        abort_unless(strlen(trim($reason)) >= 8, 422, 'A retirement reason of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $reason, $actor, $request): TradingMandate {
            $mandate = TradingMandate::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($mandate->status === 'approved', 409, 'Only approved mandates can be retired.');
            abort_unless($mandate->created_by !== $actor->id, 403, 'The mandate maker cannot retire their own mandate.');
            abort_unless($mandate->assignments()->where('status', 'active')->doesntExist(), 409, 'Revoke active trader assignments before retiring this mandate.');
            $mandate->forceFill([
                'status' => 'retired',
                'retired_by' => $actor->id,
                'retired_at' => now(),
                'retirement_reason' => $reason,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.mandate.retired', 'Approved mandate retired.', null, [
                'mandate_uuid' => $mandate->uuid,
                'reason' => $reason,
            ]);
            $maker = User::query()->find($mandate->created_by);
            if ($maker) {
                app(PlatformNotificationService::class)->send(
                    $maker, 'trading.mandate.retired', 'Trading mandate retired',
                    'Mandate '.$mandate->mandate_code.' has been retired.',
                    '/trading', 'trading_mandate', $mandate->uuid,
                );
            }

            return $mandate;
        });
    }

    public function createAssignment(array $input, User $actor, Request $request): TraderMandateAssignment
    {
        $this->authorize($actor, 'trading.assignments.manage');
        $data = validator($input, [
            'profile_uuid' => ['required', 'uuid', 'exists:trader_profiles,uuid'],
            'mandate_uuid' => ['required', 'uuid', 'exists:trading_mandates,uuid'],
            'portfolio_uuid' => ['required', 'uuid', 'exists:investment_portfolios,uuid'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ])->validate();

        return DB::transaction(function () use ($data, $actor, $request): TraderMandateAssignment {
            $profile = TraderProfile::query()->lockForUpdate()->where('uuid', $data['profile_uuid'])->firstOrFail();
            $mandate = TradingMandate::query()->lockForUpdate()->where('uuid', $data['mandate_uuid'])->firstOrFail();
            $portfolio = InvestmentPortfolio::query()->lockForUpdate()->where('uuid', $data['portfolio_uuid'])->firstOrFail();
            abort_unless($portfolio->status === 'active', 422, 'Trader assignments require an active investment portfolio.');
            abort_unless($profile->status === 'approved', 422, 'Only approved trader profiles may receive mandates.');
            abort_unless($mandate->status === 'approved', 422, 'Only approved mandates may be assigned.');
            $this->assertAssignmentDates($data['effective_from'], $data['effective_to'] ?? null, $mandate);

            $assignment = TraderMandateAssignment::create([
                'uuid' => (string) Str::uuid(),
                'trader_profile_id' => $profile->id,
                'trading_mandate_id' => $mandate->id,
                'portfolio_id' => $portfolio->id,
                'effective_from' => $data['effective_from'],
                'effective_to' => $data['effective_to'] ?? null,
                'status' => 'draft',
                'created_by' => $actor->id,
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.assignment.created', 'Trader mandate assignment created as a draft.', null, [
                'assignment_uuid' => $assignment->uuid,
                'profile_uuid' => $profile->uuid,
                'mandate_uuid' => $mandate->uuid,
                'portfolio_uuid' => $portfolio->uuid,
            ]);

            return $assignment;
        });
    }

    public function updateDraftAssignment(string $uuid, array $input, string $note, User $actor, Request $request): TraderMandateAssignment
    {
        $this->authorize($actor, 'trading.assignments.manage');
        $data = validator($input, [
            'profile_uuid' => ['required', 'uuid', 'exists:trader_profiles,uuid'],
            'mandate_uuid' => ['required', 'uuid', 'exists:trading_mandates,uuid'],
            'portfolio_uuid' => ['required', 'uuid', 'exists:investment_portfolios,uuid'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ])->validate();
        abort_unless(strlen(trim($note)) >= 8, 422, 'A draft update note of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $data, $note, $actor, $request): TraderMandateAssignment {
            $assignment = TraderMandateAssignment::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($assignment->created_by === $actor->id && $assignment->status === 'draft', 403, 'Only the assignment maker may update their draft.');
            $profile = TraderProfile::query()->lockForUpdate()->where('uuid', $data['profile_uuid'])->firstOrFail();
            $mandate = TradingMandate::query()->lockForUpdate()->where('uuid', $data['mandate_uuid'])->firstOrFail();
            $portfolio = InvestmentPortfolio::query()->lockForUpdate()->where('uuid', $data['portfolio_uuid'])->firstOrFail();
            abort_unless($portfolio->status === 'active' && $portfolio->id === $assignment->portfolio_id, 422, 'A draft assignment remains bound to its original active portfolio; create a new assignment to change portfolio.');
            abort_unless($profile->status === 'approved' && $mandate->status === 'approved' && $portfolio->status === 'active', 422, 'An assignment requires an approved trader profile and mandate plus an active portfolio.');
            $this->assertAssignmentDates($data['effective_from'], $data['effective_to'] ?? null, $mandate);
            $assignment->forceFill([
                'trader_profile_id' => $profile->id,
                'trading_mandate_id' => $mandate->id,
                'effective_from' => $data['effective_from'],
                'effective_to' => $data['effective_to'] ?? null,
                'updated_by' => $actor->id,
                'update_note' => $note,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.assignment.draft_updated', 'Trader mandate assignment draft updated.', null, [
                'assignment_uuid' => $assignment->uuid,
                'update_note' => $note,
            ]);

            return $assignment;
        });
    }

    public function submitAssignment(string $uuid, User $actor, Request $request): TraderMandateAssignment
    {
        $this->authorize($actor, 'trading.assignments.manage');

        return DB::transaction(function () use ($uuid, $actor, $request): TraderMandateAssignment {
            $assignment = TraderMandateAssignment::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($assignment->created_by === $actor->id && $assignment->status === 'draft', 403, 'Only the assignment maker may submit their draft.');
            $assignment->forceFill(['status' => 'in_review', 'submitted_at' => now()])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.assignment.submitted', 'Trader mandate assignment submitted for independent review.', null, ['assignment_uuid' => $assignment->uuid]);

            return $assignment;
        });
    }

    public function reviewAssignment(string $uuid, string $decision, string $note, User $actor, Request $request): TraderMandateAssignment
    {
        $this->authorize($actor, 'trading.assignments.review');
        abort_unless(in_array($decision, ['approve', 'reject'], true), 422);
        abort_unless(strlen(trim($note)) >= 8, 422, 'A review note of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $decision, $note, $actor, $request): TraderMandateAssignment {
            $assignment = TraderMandateAssignment::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            $profile = $assignment->profile()->lockForUpdate()->firstOrFail();
            $mandate = $assignment->mandate()->lockForUpdate()->firstOrFail();
            $portfolio = $assignment->portfolio()->lockForUpdate()->firstOrFail();
            abort_unless($assignment->status === 'in_review', 409, 'Only assignments awaiting review can be reviewed.');
            abort_unless($assignment->created_by !== $actor->id, 403, 'The assignment maker cannot approve their own assignment.');

            if ($decision === 'approve') {
                abort_unless($profile->status === 'approved' && $mandate->status === 'approved' && $portfolio->status === 'active', 422, 'An assignment requires an approved trader profile and mandate plus an active portfolio.');
                $this->assertAssignmentDates($assignment->effective_from->toDateString(), $assignment->effective_to?->toDateString(), $mandate);
                abort_unless($this->hasOverlappingActiveAssignment($assignment) === false, 409, 'An overlapping active assignment already exists for this trader and mandate.');
            }

            $assignment->forceFill([
                'status' => $decision === 'approve' ? 'active' : 'rejected',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.assignment.'.$assignment->status, 'Independent trader mandate assignment review recorded.', null, [
                'assignment_uuid' => $assignment->uuid,
                'portfolio_uuid' => $portfolio->uuid,
                'review_note' => $note,
            ]);
            $trader = User::query()->find($profile->user_id);
            if ($trader) {
                app(PlatformNotificationService::class)->send(
                    $trader, 'trading.assignment.'.$assignment->status,
                    $assignment->status === 'active' ? 'Trading mandate assigned' : 'Trading mandate assignment rejected',
                    'Your assignment for mandate '.$mandate->mandate_code.' was marked '.str_replace('_', ' ', $assignment->status).'.',
                    '/trading', 'trader_assignment', $assignment->uuid,
                );
            }

            return $assignment;
        });
    }

    public function revokeAssignment(string $uuid, string $reason, User $actor, Request $request): TraderMandateAssignment
    {
        $this->authorize($actor, 'trading.assignments.manage');
        abort_unless(strlen(trim($reason)) >= 8, 422, 'A revocation reason of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $reason, $actor, $request): TraderMandateAssignment {
            $assignment = TraderMandateAssignment::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            $profile = $assignment->profile()->lockForUpdate()->firstOrFail();
            $mandate = $assignment->mandate()->lockForUpdate()->firstOrFail();
            abort_unless($assignment->status === 'active', 409, 'Only active assignments can be revoked.');
            abort_unless($assignment->created_by !== $actor->id, 403, 'The assignment maker cannot revoke their own assignment.');
            $assignment->forceFill([
                'status' => 'revoked',
                'revoked_by' => $actor->id,
                'revoked_at' => now(),
                'revocation_reason' => $reason,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.assignment.revoked', 'Trader mandate assignment revoked.', null, [
                'assignment_uuid' => $assignment->uuid,
                'reason' => $reason,
            ]);
            $trader = User::query()->find($profile->user_id);
            if ($trader) {
                app(PlatformNotificationService::class)->send(
                    $trader, 'trading.assignment.revoked', 'Trading mandate assignment revoked',
                    'Your assignment for mandate '.$mandate->mandate_code.' has been revoked.',
                    '/trading', 'trader_assignment', $assignment->uuid,
                );
            }

            return $assignment;
        });
    }

    private function assertAssignmentDates(string $from, ?string $to, TradingMandate $mandate): void
    {
        abort_unless($from >= $mandate->effective_from->toDateString(), 422, 'Assignment begins before the mandate effective date.');
        if ($mandate->effective_to !== null) {
            abort_unless($to !== null && $to <= $mandate->effective_to->toDateString(), 422, 'Assignment must end within the mandate effective period.');
        }
    }

    private function hasOverlappingActiveAssignment(TraderMandateAssignment $assignment): bool
    {
        $to = $assignment->effective_to?->toDateString() ?? '9999-12-31';

        return TraderMandateAssignment::query()
            ->where('trader_profile_id', $assignment->trader_profile_id)
            ->where('trading_mandate_id', $assignment->trading_mandate_id)
            ->where('status', 'active')
            ->whereDate('effective_from', '<=', $to)
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $assignment->effective_from->toDateString()))
            ->exists();
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->hasPermissionTo($permission) || $actor->hasRole('super-admin'), 403);
    }
}
