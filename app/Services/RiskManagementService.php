<?php

namespace App\Services;

use App\Models\RiskLimit;
use App\Models\RiskObservation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RiskManagementService
{
    public function createLimit(array $input, User $actor, Request $request): RiskLimit
    {
        $this->authorize($actor, 'risk.limits.manage');
        $data = validator($input, [
            'metric_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/'],
            'scope_type' => ['required', Rule::in(['platform', 'portfolio', 'trader', 'investor', 'asset', 'strategy'])],
            'scope_reference' => ['nullable', 'required_unless:scope_type,platform', 'string', 'max:120'],
            'threshold_value' => ['required', 'numeric'],
            'unit' => ['required', 'string', 'max:32'],
            'currency_code' => ['nullable', 'string', 'size:3', 'exists:currencies,code'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
            'rationale' => ['required', 'string', 'min:8', 'max:1000'],
            'policy_reference' => ['nullable', 'string', 'max:255'],
            'revision_of_id' => ['nullable', 'integer', 'exists:risk_limits,id'],
        ])->validate();

        return DB::transaction(function () use ($data, $actor, $request): RiskLimit {
            $parent = null;
            if (! empty($data['revision_of_id'])) {
                $parent = RiskLimit::query()->lockForUpdate()->findOrFail($data['revision_of_id']);
                abort_unless(in_array($parent->status, ['approved', 'rejected'], true), 422, 'Only approved or rejected risk limits can be revised.');
                abort_if($parent->revision()->exists(), 409, 'A direct revision already exists for this risk limit.');
                abort_unless(
                    $parent->metric_key === $data['metric_key']
                    && $parent->scope_type === $data['scope_type']
                    && $parent->scope_reference === ($data['scope_reference'] ?? null),
                    422,
                    'A revision must retain the original metric and scope.'
                );
            }

            $limit = RiskLimit::create([
                ...$data,
                'uuid' => (string) Str::uuid(),
                'scope_reference' => $data['scope_reference'] ?? null,
                'currency_code' => $data['currency_code'] ?? null,
                'policy_reference' => $data['policy_reference'] ?? null,
                'revision_of_id' => $parent?->id,
                'status' => 'draft',
                'created_by' => $actor->id,
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'risk.limit.created', 'Risk limit draft created.', null, [
                'risk_limit_uuid' => $limit->uuid,
                'metric_key' => $limit->metric_key,
                'scope_type' => $limit->scope_type,
                'scope_reference' => $limit->scope_reference,
                'revision_of_id' => $limit->revision_of_id,
            ]);

            return $limit;
        });
    }

    public function submitLimit(string $uuid, User $actor, Request $request): RiskLimit
    {
        $this->authorize($actor, 'risk.limits.manage');

        return DB::transaction(function () use ($uuid, $actor, $request): RiskLimit {
            $limit = RiskLimit::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($limit->status === 'draft' && $limit->created_by === $actor->id, 409, 'Only the author can submit their own draft risk limit.');
            $limit->forceFill(['status' => 'in_review', 'submitted_at' => now()])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'risk.limit.submitted', 'Risk limit submitted for independent review.', null, [
                'risk_limit_uuid' => $limit->uuid,
            ]);

            return $limit;
        });
    }

    public function reviewLimit(string $uuid, string $decision, string $note, User $actor, Request $request): RiskLimit
    {
        $this->authorize($actor, 'risk.limits.review');
        abort_unless(in_array($decision, ['approve', 'reject'], true), 422);

        return DB::transaction(function () use ($uuid, $decision, $note, $actor, $request): RiskLimit {
            $limit = RiskLimit::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($limit->status === 'in_review', 409, 'This risk limit is not awaiting review.');
            abort_if($limit->created_by === $actor->id, 403, 'The risk limit maker cannot review their own submission.');

            $limit->forceFill([
                'status' => $decision === 'approve' ? 'approved' : 'rejected',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ])->save();

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'risk.limit.'.$limit->status, $note, null, [
                'risk_limit_uuid' => $limit->uuid,
                'maker_id' => $limit->created_by,
                'metric_key' => $limit->metric_key,
                'threshold_value' => $limit->threshold_value,
                'unit' => $limit->unit,
            ]);

            return $limit;
        });
    }

    public function retireLimit(string $uuid, string $reason, User $actor, Request $request): RiskLimit
    {
        $this->authorize($actor, 'risk.limits.manage');

        return DB::transaction(function () use ($uuid, $reason, $actor, $request): RiskLimit {
            $limit = RiskLimit::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($limit->status === 'approved', 409, 'Only approved risk limits can be retired.');
            abort_if($limit->created_by === $actor->id, 403, 'The risk limit maker cannot retire their own approved limit.');
            $before = ['status' => $limit->status];
            $limit->forceFill(['status' => 'retired', 'retired_by' => $actor->id, 'retired_at' => now()])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'risk.limit.retired', $reason, $before, [
                'risk_limit_uuid' => $limit->uuid,
            ]);

            return $limit;
        });
    }

    public function createObservation(array $input, User $actor, Request $request): RiskObservation
    {
        $this->authorize($actor, 'risk.observations.create');
        $data = validator($input, [
            'metric_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/'],
            'scope_type' => ['required', Rule::in(['platform', 'portfolio', 'trader', 'investor', 'asset', 'strategy'])],
            'scope_reference' => ['nullable', 'required_unless:scope_type,platform', 'string', 'max:120'],
            'observed_value' => ['nullable', 'numeric'],
            'unit' => ['nullable', 'string', 'max:32'],
            'currency_code' => ['nullable', 'string', 'size:3', 'exists:currencies,code'],
            'observed_at' => ['required', 'date'],
            'severity_label' => ['required', 'string', 'max:32'],
            'source_reference' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'min:8', 'max:5000'],
        ])->validate();

        return DB::transaction(function () use ($data, $actor, $request): RiskObservation {
            $observation = RiskObservation::create([
                ...$data,
                'uuid' => (string) Str::uuid(),
                'scope_reference' => $data['scope_reference'] ?? null,
                'currency_code' => $data['currency_code'] ?? null,
                'unit' => $data['unit'] ?? null,
                'observed_value' => $data['observed_value'] ?? null,
                'source_reference' => $data['source_reference'] ?? null,
                'source_type' => 'manual',
                'status' => 'open',
                'created_by' => $actor->id,
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'risk.observation.created', 'Manual risk observation recorded.', null, [
                'observation_uuid' => $observation->uuid,
                'metric_key' => $observation->metric_key,
                'scope_type' => $observation->scope_type,
                'severity_label' => $observation->severity_label,
                'source_type' => 'manual',
            ]);

            return $observation;
        });
    }

    public function reviewObservation(string $uuid, string $decision, string $note, User $actor, Request $request): RiskObservation
    {
        $this->authorize($actor, 'risk.observations.review');
        abort_unless(in_array($decision, ['under_review', 'resolve', 'dismiss'], true), 422);

        return DB::transaction(function () use ($uuid, $decision, $note, $actor, $request): RiskObservation {
            $observation = RiskObservation::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_if($observation->created_by === $actor->id, 403, 'The observation author cannot review their own observation.');
            abort_unless($observation->status === 'open' || ($observation->status === 'under_review' && in_array($decision, ['resolve', 'dismiss'], true)), 409, 'This observation cannot receive that review decision.');

            $status = match ($decision) {
                'under_review' => 'under_review',
                'resolve' => 'resolved',
                'dismiss' => 'dismissed',
            };
            $observation->forceFill([
                'status' => $status,
                'resolution_note' => $note,
                'resolved_by' => in_array($status, ['resolved', 'dismissed'], true) ? $actor->id : null,
                'resolved_at' => in_array($status, ['resolved', 'dismissed'], true) ? now() : null,
            ])->save();

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'risk.observation.'.$status, $note, null, [
                'observation_uuid' => $observation->uuid,
                'maker_id' => $observation->created_by,
            ]);

            return $observation;
        });
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->hasRole('super-admin') || $actor->hasPermissionTo($permission), 403);
    }
}
