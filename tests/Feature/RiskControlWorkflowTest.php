<?php

namespace Tests\Feature;

use App\Models\RiskControl;
use App\Models\Role;
use App\Models\User;
use App\Services\RiskControlService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class RiskControlWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function actors(): array
    {
        $this->seed(RolePermissionSeeder::class);
        $maker = $this->user('risk-maker@example.test');
        $reviewer = $this->user('risk-reviewer@example.test');
        $maker->roles()->attach(Role::where('slug', 'risk-officer')->firstOrFail());
        $reviewer->roles()->attach(Role::where('slug', 'management')->firstOrFail());

        return compact('maker', 'reviewer');
    }

    private function user(string $email): User
    {
        return User::create([
            'name' => 'Risk Test User',
            'email' => $email,
            'password' => Hash::make('StrongPassword!234'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }

    private function request(): Request
    {
        return Request::create('/risk', 'POST', [], [], [], ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'PHPUnit']);
    }

    private function payload(string $key = 'risk-control-key-000001'): array
    {
        return [
            'control_key' => 'platform.loss.threshold',
            'name' => 'Platform loss threshold',
            'description' => 'Management-approved platform loss threshold.',
            'metric_key' => 'platform.loss',
            'measurement_unit' => 'percent',
            'comparator' => '>',
            'threshold' => '10.00000000',
            'currency_code' => null,
            'scope_type' => 'platform',
            'scope_reference' => null,
            'effective_from' => now()->subDay()->toDateString(),
            'effective_to' => null,
            'supersedes_uuid' => null,
            'idempotency_key' => $key,
        ];
    }

    private function approvedControl(array $actors): RiskControl
    {
        $service = app(RiskControlService::class);
        $control = $service->createControl($this->payload(), $actors['maker'], $this->request());
        $service->submitControl($control->uuid, $actors['maker'], $this->request());

        return $service->reviewControl($control->uuid, 'approve', 'Independent risk policy approval.', $actors['reviewer'], $this->request());
    }

    public function test_control_requires_independent_approval_before_observations_are_accepted(): void
    {
        $actors = $this->actors();
        $service = app(RiskControlService::class);
        $control = $service->createControl($this->payload(), $actors['maker'], $this->request());

        $this->assertSame('draft', $control->status);
        $this->expectException(HttpException::class);
        $service->recordObservation([
            'control_uuid' => $control->uuid, 'observed_value' => '11.00000000',
            'measurement_unit' => 'percent', 'scope_type' => 'platform', 'source_type' => 'manual',
            'verification_status' => 'unverified', 'observed_at' => now()->toIso8601String(),
            'notes' => 'Manual observation awaiting control approval.',
        ], $actors['maker'], $this->request());
    }

    public function test_maker_cannot_approve_their_own_risk_control(): void
    {
        $actors = $this->actors();
        $service = app(RiskControlService::class);
        $control = $service->createControl($this->payload(), $actors['maker'], $this->request());
        $service->submitControl($control->uuid, $actors['maker'], $this->request());

        $this->expectException(HttpException::class);
        $service->reviewControl($control->uuid, 'approve', 'Self approval is prohibited.', $actors['maker'], $this->request());
    }

    public function test_observation_uses_exact_decimal_comparison_and_preserves_provenance(): void
    {
        $actors = $this->actors();
        $control = $this->approvedControl($actors);
        $observation = app(RiskControlService::class)->recordObservation([
            'control_uuid' => $control->uuid,
            'observed_value' => '10.00000001',
            'measurement_unit' => 'percent',
            'currency_code' => null,
            'scope_type' => 'platform',
            'scope_reference' => null,
            'source_type' => 'manual',
            'verification_status' => 'unverified',
            'source_reference' => 'MANUAL-RISK-LOG-001',
            'observed_at' => now()->toIso8601String(),
            'notes' => 'Manually reported loss observation from approved source record.',
        ], $actors['maker'], $this->request());

        $this->assertTrue($observation->is_exception);
        $this->assertSame('manual', $observation->source_type);
        $this->assertSame('unverified', $observation->verification_status);
        $this->assertSame('10.00000001', $observation->observed_value);
        $this->assertDatabaseHas('audit_logs', ['event' => 'risk.observation.recorded']);
    }

    public function test_manually_reported_observation_cannot_be_marked_independently_verified(): void
    {
        $actors = $this->actors();
        $control = $this->approvedControl($actors);

        $observation = app(RiskControlService::class)->recordObservation([
            'control_uuid' => $control->uuid,
            'observed_value' => '11.00000000',
            'measurement_unit' => 'percent',
            'scope_type' => 'platform',
            'source_type' => 'manual',
            'verification_status' => 'unverified',
            'observed_at' => now()->toIso8601String(),
            'notes' => 'Manually reported observation cannot be verified.',
        ], $actors['maker'], $this->request());

        $this->expectException(HttpException::class);
        app(RiskControlService::class)->verifyObservation($observation->uuid, 'Manual source cannot be independently verified.', $actors['reviewer'], $this->request());
    }

    public function test_approved_control_is_immutable_and_new_version_must_supersede_it(): void
    {
        $actors = $this->actors();
        $control = $this->approvedControl($actors);
        $control->name = 'Tampered control name';

        try {
            $control->save();
            $this->fail('Approved controls must be immutable.');
        } catch (LogicException) {
            $this->assertSame('Platform loss threshold', $control->fresh()->name);
        }

        app(RiskControlService::class)->retireControl($control->uuid, 'Management approved retirement before version change.', $actors['reviewer'], $this->request());
        $payload = $this->payload('risk-control-key-000002');
        $payload['supersedes_uuid'] = $control->uuid;
        $payload['threshold'] = '12.00000000';
        $version = app(RiskControlService::class)->createControl($payload, $actors['maker'], $this->request());
        $this->assertSame(2, $version->version);
        $this->assertSame($control->id, $version->supersedes_id);
        $this->assertSame('draft', $version->status);
    }

    public function test_external_observation_is_verified_only_by_a_different_authorised_reviewer(): void
    {
        $actors = $this->actors();
        $control = $this->approvedControl($actors);
        $service = app(RiskControlService::class);
        $observation = $service->recordObservation([
            'control_uuid' => $control->uuid,
            'observed_value' => '9.00000000',
            'measurement_unit' => 'percent',
            'scope_type' => 'platform',
            'source_type' => 'external',
            'verification_status' => 'unverified',
            'source_reference' => 'BROKER-STATEMENT-2026-001',
            'observed_at' => now()->toIso8601String(),
            'notes' => 'External observation awaiting independent verification.',
        ], $actors['maker'], $this->request());

        $verification = $service->verifyObservation($observation->uuid, 'Compared with the original external source statement.', $actors['reviewer'], $this->request());

        $this->assertSame($observation->id, $verification->risk_observation_id);
        $this->assertSame($actors['reviewer']->id, $verification->verified_by);
        $this->assertDatabaseHas('audit_logs', ['event' => 'risk.observation.verified']);
    }

    public function test_risk_observations_are_append_only_at_model_level(): void
    {
        $actors = $this->actors();
        $control = $this->approvedControl($actors);
        $observation = app(RiskControlService::class)->recordObservation([
            'control_uuid' => $control->uuid, 'observed_value' => '9.00000000',
            'measurement_unit' => 'percent', 'scope_type' => 'platform',
            'source_type' => 'external', 'verification_status' => 'unverified',
            'source_reference' => 'EXTERNAL-UNVERIFIED-001',
            'observed_at' => now()->toIso8601String(),
            'notes' => 'External verified observation from a controlled source.',
        ], $actors['maker'], $this->request());
        $observation->notes = 'Tampered observation';

        $this->expectException(LogicException::class);
        $observation->save();
    }


    public function test_risk_observation_review_is_independent_and_append_only(): void
    {
        $actors = $this->actors();
        $control = $this->approvedControl($actors);
        $service = app(RiskControlService::class);
        $observation = $service->recordObservation([
            'control_uuid' => $control->uuid,
            'observed_value' => '11.00000000',
            'measurement_unit' => 'percent',
            'scope_type' => 'platform',
            'source_type' => 'manual',
            'verification_status' => 'unverified',
            'observed_at' => now()->toIso8601String(),
            'notes' => 'Manual observation awaiting independent risk review.',
        ], $actors['maker'], $this->request());

        try {
            $service->reviewObservation($observation->uuid, 'under_review', 'Self review is prohibited.', $actors['maker'], $this->request());
            $this->fail('The observation maker cannot review their own observation.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $review = $service->reviewObservation($observation->uuid, 'under_review', 'Independent review has started.', $actors['reviewer'], $this->request());
        $this->assertSame('under_review', $review->status);

        $resolved = $service->reviewObservation($observation->uuid, 'resolve', 'Review completed with no further action.', $actors['reviewer'], $this->request());
        $this->assertSame('resolved', $resolved->status);
        $this->assertCount(2, $observation->fresh()->reviews);
        $this->assertDatabaseHas('audit_logs', ['event' => 'risk.observation.resolved']);

        $this->expectException(LogicException::class);
        $resolved->note = 'Tampered review note';
        $resolved->save();
    }

    public function test_postgres_rejects_direct_risk_control_and_observation_mutations(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL-only risk database guards.');
        }

        $actors = $this->actors();
        $control = $this->approvedControl($actors);
        try {
            DB::transaction(fn () => DB::table('risk_controls')->where('id', $control->id)->update(['name' => 'Direct SQL tampering']));
            $this->fail('PostgreSQL must reject direct approved control mutation.');
        } catch (QueryException) {
            $this->assertDatabaseHas('risk_controls', ['id' => $control->id, 'name' => 'Platform loss threshold']);
        }

        try {
            DB::transaction(fn () => DB::table('risk_observations')->insert([
                'uuid' => '123e4567-e89b-12d3-a456-426614174099',
                'risk_control_id' => $control->id,
                'observed_value' => '9.00000000',
                'measurement_unit' => 'wrong-unit',
                'currency_code' => null,
                'scope_type' => 'platform',
                'scope_reference' => null,
                'source_type' => 'external',
                'verification_status' => 'unverified',
                'source_reference' => 'PG-MISMATCHED-SOURCE',
                'observed_at' => now(),
                'notes' => 'Direct SQL observation with mismatched metric unit.',
                'is_exception' => false,
                'recorded_by' => $actors['maker']->id,
                'created_at' => now(),
            ]));
            $this->fail('PostgreSQL must reject observations that do not match their control.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('risk_observations', ['uuid' => '123e4567-e89b-12d3-a456-426614174099']);
        }

        $observation = app(RiskControlService::class)->recordObservation([
            'control_uuid' => $control->uuid, 'observed_value' => '9.00000000',
            'measurement_unit' => 'percent', 'scope_type' => 'platform',
            'source_type' => 'external', 'verification_status' => 'unverified',
            'source_reference' => 'EXTERNAL-UNVERIFIED-002',
            'observed_at' => now()->toIso8601String(),
            'notes' => 'External verified observation from a controlled source.',
        ], $actors['maker'], $this->request());
        $verification = app(RiskControlService::class)->verifyObservation($observation->uuid, 'Independent source document comparison completed.', $actors['reviewer'], $this->request());
        try {
            DB::transaction(fn () => DB::table('risk_observation_verifications')->where('id', $verification->id)->update(['verification_note' => 'Tampered verification']));
            $this->fail('PostgreSQL must reject direct verification record mutation.');
        } catch (QueryException) {
            $this->assertDatabaseHas('risk_observation_verifications', ['id' => $verification->id, 'verification_note' => 'Independent source document comparison completed.']);
        }
        try {
            DB::transaction(fn () => DB::table('risk_observations')->where('id', $observation->id)->update(['notes' => 'Direct SQL tampering']));
            $this->fail('PostgreSQL must reject direct observation mutation.');
        } catch (QueryException) {
            $this->assertDatabaseHas('risk_observations', ['id' => $observation->id, 'notes' => 'External verified observation from a controlled source.']);
        }
        try {
            DB::transaction(fn () => DB::table('risk_observation_reviews')->insert([
                'risk_observation_id' => $observation->id,
                'status' => 'resolved',
                'note' => 'Direct SQL cannot skip the review stage.',
                'reviewed_by' => $actors['reviewer']->id,
                'reviewed_at' => now(),
                'created_at' => now(),
            ]));
            $this->fail('PostgreSQL must reject skipping the under-review stage.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('risk_observation_reviews', ['risk_observation_id' => $observation->id]);
        }
        $review = app(RiskControlService::class)->reviewObservation($observation->uuid, 'under_review', 'Independent review event recorded.', $actors['reviewer'], $this->request());
        try {
            DB::transaction(fn () => DB::table('risk_observation_reviews')->where('id', $review->id)->update(['note' => 'Tampered review']));
            $this->fail('PostgreSQL must reject direct risk review event mutation.');
        } catch (QueryException) {
            $this->assertDatabaseHas('risk_observation_reviews', ['id' => $review->id, 'note' => 'Independent review event recorded.']);
        }
    }
}
