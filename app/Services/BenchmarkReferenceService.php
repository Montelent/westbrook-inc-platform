<?php

namespace App\Services;

use App\Models\BenchmarkIndex;
use App\Models\BenchmarkObservation;
use App\Models\BenchmarkObservationReview;
use App\Models\Currency;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BenchmarkReferenceService
{
    public function createBenchmark(array $input, User $actor, Request $request): BenchmarkIndex
    {
        $this->authorize($actor, 'benchmark.manage');
        $input['benchmark_code'] = strtoupper(trim((string) ($input['benchmark_code'] ?? '')));
        $input['currency_code'] = strtoupper(trim((string) ($input['currency_code'] ?? '')));
        $data = validator($input, [
            'benchmark_code' => ['required', 'string', 'max:64', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', 'unique:benchmark_indices,benchmark_code'],
            'name' => ['required', 'string', 'min:2', 'max:180'],
            'benchmark_type' => ['required', 'in:equity_index,fixed_income_index,commodity_index,currency_index,custom'],
            'currency_code' => ['required', 'string', 'size:3', 'exists:currencies,code'],
            'provider_name' => ['nullable', 'string', 'max:160'],
            'methodology_reference' => ['nullable', 'string', 'max:255'],
        ])->validate();

        return DB::transaction(function () use ($data, $actor, $request): BenchmarkIndex {
            $currency = Currency::query()->lockForUpdate()->where('code', $data['currency_code'])->firstOrFail();
            abort_unless($currency->is_active, 422, 'Benchmark currency must be active.');
            $benchmark = BenchmarkIndex::create([
                ...$data,
                'uuid' => (string) Str::uuid(),
                'status' => 'active',
                'created_by' => $actor->id,
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'benchmark.created', 'Benchmark reference created.', null, [
                'benchmark_uuid' => $benchmark->uuid,
                'benchmark_code' => $benchmark->benchmark_code,
                'currency_code' => $benchmark->currency_code,
                'benchmark_type' => $benchmark->benchmark_type,
            ]);

            return $benchmark;
        });
    }

    public function recordObservation(array $input, string $benchmarkUuid, User $actor, Request $request): BenchmarkObservation
    {
        $this->authorize($actor, 'benchmark.observations.record');
        abort_unless($actor->status === 'active', 403);
        $data = validator($input, [
            'as_of_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'index_level' => ['required', 'numeric', 'gt:0', 'decimal:0,12'],
            'source_type' => ['required', 'in:published_reference,provider,manual'],
            'source_reference' => ['required', 'string', 'min:2', 'max:180'],
            'payload_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ])->validate();

        return DB::transaction(function () use ($data, $benchmarkUuid, $actor, $request): BenchmarkObservation {
            $benchmark = BenchmarkIndex::query()->lockForUpdate()->where('uuid', $benchmarkUuid)->firstOrFail();
            abort_unless($benchmark->status === 'active', 422, 'Only active benchmarks can receive observations.');
            $observation = BenchmarkObservation::create([
                ...$data,
                'uuid' => (string) Str::uuid(),
                'benchmark_id' => $benchmark->id,
                'recorded_by' => $actor->id,
                'received_at' => now(),
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'benchmark.observation.recorded', 'Benchmark observation recorded for independent review.', null, [
                'benchmark_uuid' => $benchmark->uuid,
                'observation_uuid' => $observation->uuid,
                'as_of_date' => $observation->as_of_date->toDateString(),
                'source_reference' => $observation->source_reference,
            ]);

            return $observation;
        });
    }

    public function reviewObservation(string $observationUuid, string $decision, string $note, User $actor, Request $request): BenchmarkObservationReview
    {
        $this->authorize($actor, 'benchmark.observations.review');
        abort_unless($actor->status === 'active', 403);
        abort_unless(in_array($decision, ['accept', 'quarantine'], true), 422);
        abort_unless(strlen(trim($note)) >= 8 && strlen($note) <= 1000, 422, 'A review note of at least 8 characters is required.');

        return DB::transaction(function () use ($observationUuid, $decision, $note, $actor, $request): BenchmarkObservationReview {
            $observation = BenchmarkObservation::query()->lockForUpdate()->where('uuid', $observationUuid)->firstOrFail();
            abort_unless($observation->recorded_by !== $actor->id, 403, 'The observation recorder cannot review their own record.');
            abort_unless(! $observation->review()->exists(), 409, 'This benchmark observation already has a final review.');

            $review = BenchmarkObservationReview::create([
                'uuid' => (string) Str::uuid(),
                'benchmark_observation_id' => $observation->id,
                'decision' => $decision === 'accept' ? 'accepted' : 'quarantined',
                'note' => $note,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'benchmark.observation.'.$review->decision, 'Independent benchmark observation review recorded.', null, [
                'benchmark_uuid' => $observation->benchmark->uuid,
                'observation_uuid' => $observation->uuid,
                'review_uuid' => $review->uuid,
                'decision' => $review->decision,
            ]);

            return $review;
        });
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->hasPermissionTo($permission) || $actor->hasRole('super-admin'), 403);
    }
}
