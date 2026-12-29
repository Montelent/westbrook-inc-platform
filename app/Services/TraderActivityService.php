<?php

namespace App\Services;

use App\Models\TraderActivityRecord;
use App\Models\TraderMandateAssignment;
use App\Models\TraderProfile;
use App\Models\TradingMandate;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TraderActivityService
{
    public function create(array $input, User $actor, Request $request): TraderActivityRecord
    {
        $this->authorize($actor, 'trading.activity.create.own');
        abort_unless($actor->hasRole('trader') && $actor->status === 'active', 403, 'Only an active trader may record own activity.');
        $data = $this->validated($input);

        return DB::transaction(function () use ($data, $actor, $request): TraderActivityRecord {
            $profile = TraderProfile::query()->lockForUpdate()->where('user_id', $actor->id)->firstOrFail();
            $assignment = TraderMandateAssignment::query()->lockForUpdate()->where('uuid', $data['assignment_uuid'])->firstOrFail();
            $mandate = TradingMandate::query()->lockForUpdate()->findOrFail($assignment->trading_mandate_id);
            $this->assertEligibleAssignment($profile, $assignment, $mandate, $data['trade_date']);

            $record = TraderActivityRecord::create([
                ...$this->recordData($data),
                'uuid' => (string) Str::uuid(),
                'activity_code' => 'ACT-'.Str::upper((string) Str::ulid()),
                'trader_profile_id' => $profile->id,
                'trader_mandate_assignment_id' => $assignment->id,
                'trading_mandate_id' => $mandate->id,
                'status' => 'draft',
                'created_by' => $actor->id,
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.activity.created', 'Trader activity record created as a draft.', null, [
                'activity_uuid' => $record->uuid,
                'activity_code' => $record->activity_code,
                'assignment_uuid' => $assignment->uuid,
                'source_type' => $record->source_type,
            ]);

            return $record;
        });
    }

    public function updateDraft(string $uuid, array $input, string $note, User $actor, Request $request): TraderActivityRecord
    {
        $this->authorize($actor, 'trading.activity.create.own');
        abort_unless(strlen(trim($note)) >= 8, 422, 'A draft update note of at least 8 characters is required.');
        $data = $this->validated($input);

        return DB::transaction(function () use ($uuid, $data, $note, $actor, $request): TraderActivityRecord {
            $record = TraderActivityRecord::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($record->created_by === $actor->id && $record->status === 'draft', 403, 'Only the trader may update their own draft activity.');
            $profile = TraderProfile::query()->lockForUpdate()->where('user_id', $actor->id)->firstOrFail();
            $assignment = TraderMandateAssignment::query()->lockForUpdate()->where('uuid', $data['assignment_uuid'])->firstOrFail();
            $mandate = TradingMandate::query()->lockForUpdate()->findOrFail($assignment->trading_mandate_id);
            $this->assertEligibleAssignment($profile, $assignment, $mandate, $data['trade_date']);

            $record->forceFill([
                ...$this->recordData($data),
                'trader_profile_id' => $profile->id,
                'trader_mandate_assignment_id' => $assignment->id,
                'trading_mandate_id' => $mandate->id,
                'updated_by' => $actor->id,
                'update_note' => $note,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.activity.draft_updated', 'Trader activity draft updated.', null, [
                'activity_uuid' => $record->uuid,
                'update_note' => $note,
            ]);

            return $record;
        });
    }

    public function submit(string $uuid, User $actor, Request $request): TraderActivityRecord
    {
        $this->authorize($actor, 'trading.activity.submit.own');

        return DB::transaction(function () use ($uuid, $actor, $request): TraderActivityRecord {
            $record = TraderActivityRecord::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($record->created_by === $actor->id && $record->status === 'draft', 403, 'Only the owner may submit their draft activity.');
            $profile = TraderProfile::query()->lockForUpdate()->findOrFail($record->trader_profile_id);
            $assignment = TraderMandateAssignment::query()->lockForUpdate()->findOrFail($record->trader_mandate_assignment_id);
            $mandate = TradingMandate::query()->lockForUpdate()->findOrFail($record->trading_mandate_id);
            $this->assertEligibleAssignment($profile, $assignment, $mandate, $record->trade_date->toDateString());
            $record->forceFill(['status' => 'in_review', 'submitted_at' => now()])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.activity.submitted', 'Trader activity submitted for independent source review.', null, [
                'activity_uuid' => $record->uuid,
                'activity_code' => $record->activity_code,
            ]);

            return $record;
        });
    }

    public function review(string $uuid, string $decision, string $note, User $actor, Request $request): TraderActivityRecord
    {
        $this->authorize($actor, 'trading.activity.verify');
        abort_unless(in_array($decision, ['verify', 'reject'], true), 422);
        abort_unless(strlen(trim($note)) >= 8, 422, 'An independent review note of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $decision, $note, $actor, $request): TraderActivityRecord {
            $record = TraderActivityRecord::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($record->status === 'in_review', 409, 'Only submitted activity records can be reviewed.');
            abort_unless($record->created_by !== $actor->id, 403, 'The activity maker cannot verify their own record.');
            $record->forceFill([
                'status' => $decision === 'verify' ? 'verified' : 'rejected',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'trading.activity.'.$record->status, 'Independent trader activity source review recorded.', null, [
                'activity_uuid' => $record->uuid,
                'activity_code' => $record->activity_code,
                'review_note' => $note,
            ]);
            $trader = User::query()->find($record->created_by);
            if ($trader) {
                app(PlatformNotificationService::class)->send(
                    $trader, 'trading.activity.'.$record->status,
                    $record->status === 'verified' ? 'Trader activity verified' : 'Trader activity requires attention',
                    $record->activity_code.' was marked '.str_replace('_', ' ', $record->status).'.',
                    '/trading/activity', 'trader_activity', $record->uuid,
                );
            }

            return $record;
        });
    }

    private function validated(array $input): array
    {
        $input['currency_code'] = strtoupper((string) ($input['currency_code'] ?? ''));

        return validator($input, [
            'assignment_uuid' => ['required', 'uuid', 'exists:trader_mandate_assignments,uuid'],
            'trade_date' => ['required', 'date_format:Y-m-d'],
            'executed_at' => ['required', 'date'],
            'instrument_name' => ['required', 'string', 'min:2', 'max:160'],
            'instrument_code' => ['nullable', 'string', 'max:80'],
            'side' => ['required', 'in:buy,sell'],
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,8', 'regex:/^\d{1,16}(\.\d{1,8})?$/'],
            'execution_price' => ['required', 'numeric', 'gt:0', 'decimal:0,8', 'regex:/^\d{1,16}(\.\d{1,8})?$/'],
            'currency_code' => ['required', 'regex:/^[A-Z]{3}$/'],
            'broker_reference' => ['nullable', 'string', 'max:120'],
            'source_type' => ['required', 'in:broker_statement,broker_report,mt5_export,manual_record,other'],
            'source_reference' => ['required', 'string', 'min:3', 'max:255'],
            'source_note' => ['required', 'string', 'min:8', 'max:1000'],
        ])->validate();
    }

    private function recordData(array $data): array
    {
        unset($data['assignment_uuid']);

        return $data;
    }

    private function assertEligibleAssignment(TraderProfile $profile, TraderMandateAssignment $assignment, TradingMandate $mandate, string $tradeDate): void
    {
        abort_unless($profile->status === 'approved', 403, 'Only approved trader profiles may submit activity.');
        abort_unless($assignment->trader_profile_id === $profile->id && $assignment->status === 'active', 403, 'Activity must use an active assignment belonging to the trader.');
        abort_unless($mandate->status === 'approved' && $assignment->trading_mandate_id === $mandate->id, 403, 'Activity must use an approved assigned mandate.');
        abort_unless($tradeDate >= $assignment->effective_from->toDateString()
            && ($assignment->effective_to === null || $tradeDate <= $assignment->effective_to->toDateString())
            && $tradeDate >= $mandate->effective_from->toDateString()
            && ($mandate->effective_to === null || $tradeDate <= $mandate->effective_to->toDateString()), 422, 'Trade date must fall within the approved mandate assignment and mandate effective dates.');
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->hasPermissionTo($permission) || $actor->hasRole('super-admin'), 403);
    }
}
