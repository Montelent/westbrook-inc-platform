<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\RiskControl;
use App\Models\RiskObservation;
use App\Models\RiskObservationVerification;
use App\Models\RiskObservationReview;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RiskControlService
{
    public function createControl(array $input, User $actor, Request $request): RiskControl
    {
        $this->authorize($actor, 'risk.controls.create');
        $data = validator($input, [
            'control_key' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9][a-z0-9._-]*$/'],
            'name' => ['required', 'string', 'min:3', 'max:160'],
            'description' => ['required', 'string', 'min:8', 'max:1000'],
            'metric_key' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9][a-z0-9._-]*$/'],
            'measurement_unit' => ['required', 'string', 'max:32'],
            'comparator' => ['required', 'in:>,>=,<,<='],
            'threshold' => ['required', 'regex:/^-?(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,8})?$/D'],
            'currency_code' => ['nullable', 'string', 'size:3', 'exists:currencies,code'],
            'scope_type' => ['required', 'in:platform,trader,portfolio'],
            'scope_reference' => ['nullable', 'string', 'max:120', 'required_unless:scope_type,platform'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
            'supersedes_uuid' => ['nullable', 'uuid', 'exists:risk_controls,uuid'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ])->validate();

        abort_unless($data['scope_type'] !== 'platform' || empty($data['scope_reference']), 422, 'Platform-wide controls cannot have a scope reference.');

        if (filled($data['currency_code'] ?? null)) {
            $data['currency_code'] = strtoupper($data['currency_code']);
            abort_unless(Currency::query()->where('code', $data['currency_code'])->where('is_active', true)->exists(), 422, 'The control currency is inactive.');
        }

        $supersedesUuid = $data['supersedes_uuid'] ?? null;
        unset($data['supersedes_uuid']);
        $payloadHash = hash('sha256', json_encode([...$data, 'supersedes_uuid' => $supersedesUuid], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($data, $supersedesUuid, $payloadHash, $actor, $request): RiskControl {
            $existing = RiskControl::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                abort_unless(hash_equals((string) $existing->payload_hash, $payloadHash), 409, 'This idempotency key was already used with different risk control data.');

                return $existing;
            }

            $parent = null;
            $version = 1;
            if ($supersedesUuid !== null) {
                $parent = RiskControl::query()->lockForUpdate()->where('uuid', $supersedesUuid)->firstOrFail();
                abort_unless(in_array($parent->status, ['retired', 'rejected'], true), 422, 'Retire an approved control before creating its next version; rejected controls may be revised directly.');
                abort_unless($parent->control_key === $data['control_key'], 422, 'A new version must retain the original control key.');
                $latest = RiskControl::query()->where('control_key', $parent->control_key)->orderByDesc('version')->lockForUpdate()->firstOrFail();
                abort_unless($latest->id === $parent->id, 409, 'Only the latest version can be superseded.');
                $version = $parent->version + 1;
            } else {
                abort_unless(RiskControl::query()->where('control_key', $data['control_key'])->exists() === false, 409, 'This control key already exists. Create a new version instead.');
            }

            $control = RiskControl::create([
                ...$data,
                'uuid' => (string) Str::uuid(),
                'version' => $version,
                'status' => 'draft',
                'supersedes_id' => $parent?->id,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->id,
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'risk.control.created', 'Risk control definition created as a draft.', null, [
                'control_uuid' => $control->uuid,
                'control_key' => $control->control_key,
                'version' => $control->version,
                'metric_key' => $control->metric_key,
                'measurement_unit' => $control->measurement_unit,
                'comparator' => $control->comparator,
                'threshold' => $control->threshold,
                'currency_code' => $control->currency_code,
                'scope_type' => $control->scope_type,
                'scope_reference' => $control->scope_reference,
                'effective_from' => $control->effective_from->toDateString(),
                'effective_to' => $control->effective_to?->toDateString(),
                'supersedes_uuid' => $parent?->uuid,
            ]);

            return $control;
        });
    }

    public function submitControl(string $uuid, User $actor, Request $request): RiskControl
    {
        $this->authorize($actor, 'risk.controls.create');

        return DB::transaction(function () use ($uuid, $actor, $request): RiskControl {
            $control = RiskControl::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($control->status === 'draft' && $control->created_by === $actor->id, 409, 'Only the control maker can submit their own draft.');
            $control->forceFill(['status' => 'in_review', 'submitted_at' => now()])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'risk.control.submitted', 'Risk control submitted for independent approval.', null, ['control_uuid' => $control->uuid]);

            return $control;
        });
    }

    public function reviewControl(string $uuid, string $decision, string $note, User $actor, Request $request): RiskControl
    {
        $this->authorize($actor, 'risk.controls.review');
        abort_unless(in_array($decision, ['approve', 'reject'], true), 422);

        return DB::transaction(function () use ($uuid, $decision, $note, $actor, $request): RiskControl {
            $control = RiskControl::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($control->status === 'in_review', 409, 'Only controls awaiting review can be reviewed.');
            abort_unless($control->created_by !== $actor->id, 403, 'The maker cannot approve or reject their own control.');
            $control->forceFill([
                'status' => $decision === 'approve' ? 'approved' : 'rejected',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'risk.control.'.$control->status, 'Independent risk control review recorded.', null, [
                'control_uuid' => $control->uuid,
                'control_key' => $control->control_key,
                'version' => $control->version,
                'review_note' => $note,
            ]);

            return $control;
        });
    }

    public function retireControl(string $uuid, string $reason, User $actor, Request $request): RiskControl
    {
        $this->authorize($actor, 'risk.controls.retire');

        return DB::transaction(function () use ($uuid, $reason, $actor, $request): RiskControl {
            $control = RiskControl::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($control->status === 'approved', 409, 'Only an approved control can be retired.');
            abort_unless($control->created_by !== $actor->id, 403, 'The original maker cannot retire their own control.');
            $control->forceFill([
                'status' => 'retired',
                'retired_by' => $actor->id,
                'retired_at' => now(),
                'retirement_reason' => $reason,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'risk.control.retired', 'Approved risk control retired with reason.', null, [
                'control_uuid' => $control->uuid,
                'control_key' => $control->control_key,
                'version' => $control->version,
                'reason' => $reason,
            ]);

            return $control;
        });
    }

    public function recordObservation(array $input, User $actor, Request $request): RiskObservation
    {
        $this->authorize($actor, 'risk.observations.record');
        $data = validator($input, [
            'control_uuid' => ['required', 'uuid', 'exists:risk_controls,uuid'],
            'observed_value' => ['required', 'regex:/^-?(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,8})?$/D'],
            'measurement_unit' => ['required', 'string', 'max:32'],
            'currency_code' => ['nullable', 'string', 'size:3', 'exists:currencies,code'],
            'scope_type' => ['required', 'in:platform,trader,portfolio'],
            'scope_reference' => ['nullable', 'string', 'max:120', 'required_unless:scope_type,platform'],
            'source_type' => ['required', 'in:system,external,manual,estimated'],
            'verification_status' => ['required', 'in:unverified,estimated'],
            'source_reference' => ['nullable', 'string', 'max:160'],
            'observed_at' => ['required', 'date'],
            'notes' => ['required', 'string', 'min:8', 'max:1000'],
        ])->validate();

        $validProvenance = match ($data['source_type']) {
            'manual', 'system', 'external' => $data['verification_status'] === 'unverified',
            'estimated' => $data['verification_status'] === 'estimated',
        };
        abort_unless($validProvenance, 422, 'New observations must start unverified, except estimates which must retain estimated status. Independent verification is a separate review action.');

        abort_unless($data['scope_type'] !== 'platform' || empty($data['scope_reference']), 422, 'Platform-wide observations cannot have a scope reference.');
        $data['currency_code'] = isset($data['currency_code']) ? strtoupper($data['currency_code']) : null;

        return DB::transaction(function () use ($data, $actor, $request): RiskObservation {
            $control = RiskControl::query()->lockForUpdate()->where('uuid', $data['control_uuid'])->firstOrFail();
            abort_unless($control->status === 'approved', 422, 'Observations can only be recorded against an approved risk control.');
            $observedAt = Carbon::parse($data['observed_at']);
            abort_unless($observedAt->lessThanOrEqualTo(now()), 422, 'Future-dated observations are not accepted.');
            abort_unless($observedAt->toDateString() >= $control->effective_from->toDateString()
                && ($control->effective_to === null || $observedAt->toDateString() <= $control->effective_to->toDateString()), 422, 'The observation date is outside the control effective period.');
            abort_unless($control->measurement_unit === $data['measurement_unit'], 422, 'The observation measurement unit does not match the control.');
            abort_unless($control->currency_code === $data['currency_code'], 422, 'The observation currency does not match the control.');
            if ($data['currency_code'] !== null) {
                abort_unless(Currency::query()->where('code', $data['currency_code'])->where('is_active', true)->exists(), 422, 'The observation currency is inactive.');
            }
            abort_unless($control->scope_type === $data['scope_type'] && $control->scope_reference === ($data['scope_reference'] ?? null), 422, 'The observation scope does not match the control.');

            $breached = DB::table('risk_controls')
                ->where('id', $control->id)
                ->whereRaw('CAST(? AS DECIMAL(24,8)) '.$control->comparator.' threshold', [$data['observed_value']])
                ->exists();

            $observation = RiskObservation::create([
                'uuid' => (string) Str::uuid(),
                'risk_control_id' => $control->id,
                'observed_value' => $data['observed_value'],
                'measurement_unit' => $data['measurement_unit'],
                'currency_code' => $data['currency_code'],
                'scope_type' => $data['scope_type'],
                'scope_reference' => $data['scope_reference'] ?? null,
                'source_type' => $data['source_type'],
                'verification_status' => $data['verification_status'],
                'source_reference' => $data['source_reference'] ?? null,
                'observed_at' => $observedAt,
                'notes' => $data['notes'],
                'is_exception' => $breached,
                'recorded_by' => $actor->id,
                'created_at' => now(),
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'risk.observation.recorded', 'Source-labelled risk observation recorded.', null, [
                'observation_uuid' => $observation->uuid,
                'control_uuid' => $control->uuid,
                'observed_value' => $observation->observed_value,
                'measurement_unit' => $observation->measurement_unit,
                'currency_code' => $observation->currency_code,
                'scope_type' => $observation->scope_type,
                'scope_reference' => $observation->scope_reference,
                'observed_at' => $observation->observed_at->toIso8601String(),
                'is_exception' => $observation->is_exception,
                'source_type' => $observation->source_type,
                'verification_status' => $observation->verification_status,
            ]);

            return $observation;
        });
    }

    public function verifyObservation(string $uuid, string $note, User $actor, Request $request): RiskObservationVerification
    {
        $this->authorize($actor, 'risk.observations.verify');

        return DB::transaction(function () use ($uuid, $note, $actor, $request): RiskObservationVerification {
            $observation = RiskObservation::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless(in_array($observation->source_type, ['system', 'external'], true), 422, 'Only system-derived or external observations may be independently verified.');
            abort_unless(filled($observation->source_reference), 422, 'A source reference is required before independent verification.');
            abort_unless(strlen(trim($note)) >= 8, 422, 'A verification note of at least 8 characters is required.');
            abort_unless($observation->verification_status === 'unverified', 409, 'Only unverified observations may be verified.');
            abort_unless($observation->recorded_by !== $actor->id, 403, 'The observation recorder cannot independently verify their own observation.');
            abort_unless($observation->verification()->exists() === false, 409, 'This observation already has a verification record.');

            $verification = RiskObservationVerification::create([
                'risk_observation_id' => $observation->id,
                'verified_by' => $actor->id,
                'verification_note' => $note,
                'verified_at' => now(),
                'created_at' => now(),
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'risk.observation.verified', 'Independent risk observation verification recorded.', null, [
                'observation_uuid' => $observation->uuid,
                'source_type' => $observation->source_type,
                'verification_note' => $note,
            ]);

            return $verification;
        });
    }

    public function reviewObservation(string $uuid, string $decision, string $note, User $actor, Request $request): RiskObservationReview
    {
        $this->authorize($actor, 'risk.observations.review');
        abort_unless(in_array($decision, ['under_review', 'resolve', 'dismiss'], true), 422);
        abort_unless(strlen(trim($note)) >= 8, 422, 'A review note of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $decision, $note, $actor, $request): RiskObservationReview {
            $observation = RiskObservation::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($observation->recorded_by !== $actor->id, 403, 'The observation recorder cannot review their own observation.');

            $latest = $observation->reviews()->first();
            if ($latest === null) {
                abort_unless($decision === 'under_review', 409, 'An observation must enter review before it can be resolved or dismissed.');
            } else {
                abort_unless($latest->status === 'under_review' && in_array($decision, ['resolve', 'dismiss'], true), 409, 'This observation cannot receive that review transition.');
            }

            $status = match ($decision) {
                'under_review' => 'under_review',
                'resolve' => 'resolved',
                'dismiss' => 'dismissed',
            };
            $review = RiskObservationReview::create([
                'risk_observation_id' => $observation->id,
                'status' => $status,
                'note' => $note,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'created_at' => now(),
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'risk.observation.'.$status, 'Risk observation review transition recorded.', null, [
                'observation_uuid' => $observation->uuid,
                'maker_id' => $observation->recorded_by,
                'review_note' => $note,
            ]);

            return $review;
        });
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->hasPermissionTo($permission) || $actor->hasRole('super-admin'), 403);
    }
}
