<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Role;
use App\Models\User;
use App\Services\RiskManagementService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class PostgresRiskManagementGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL-only risk management constraints.');
        }
    }

    public function test_postgres_protects_approved_risk_limits_and_manual_observation_facts(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $role = Role::where('slug', 'risk-officer')->firstOrFail();
        $maker = $this->user('risk-pg-maker@example.test', $role);
        $reviewer = $this->user('risk-pg-reviewer@example.test', $role);
        Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'minor_units' => 2, 'is_active' => true]);

        $service = app(RiskManagementService::class);
        $request = Request::create('/risk', 'POST', [], [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $limit = $service->createLimit([
            'metric_key' => 'portfolio.drawdown',
            'scope_type' => 'platform',
            'threshold_value' => '10.00000000',
            'unit' => 'percent',
            'effective_from' => now()->toDateString(),
            'rationale' => 'Management-approved risk policy threshold.',
        ], $maker, $request);
        $service->submitLimit($limit->uuid, $maker, $request);
        $approved = $service->reviewLimit($limit->uuid, 'approve', 'Independent PostgreSQL review.', $reviewer, $request);

        try {
            DB::transaction(fn () => DB::table('risk_limits')->where('id', $approved->id)->update(['threshold_value' => '99.00000000']));
            $this->fail('PostgreSQL must reject changes to approved risk limit terms.');
        } catch (QueryException) {
            $this->assertDatabaseHas('risk_limits', ['id' => $approved->id, 'threshold_value' => '10.00000000']);
        }

        try {
            DB::transaction(fn () => DB::table('risk_limits')->where('id', $approved->id)->delete());
            $this->fail('PostgreSQL must retain approved risk limits.');
        } catch (QueryException) {
            $this->assertDatabaseHas('risk_limits', ['id' => $approved->id, 'status' => 'approved']);
        }

        $unapproved = $service->createLimit([
            'metric_key' => 'portfolio.volatility',
            'scope_type' => 'platform',
            'threshold_value' => '5.00000000',
            'unit' => 'percent',
            'effective_from' => now()->toDateString(),
            'rationale' => 'Second policy draft for database guard testing.',
        ], $maker, $request);
        try {
            DB::transaction(fn () => DB::table('risk_limits')->where('id', $unapproved->id)->update(['status' => 'approved']));
            $this->fail('PostgreSQL must reject approval without independent review metadata.');
        } catch (QueryException) {
            $this->assertDatabaseHas('risk_limits', ['id' => $unapproved->id, 'status' => 'draft']);
        }

        $observation = $service->createObservation([
            'metric_key' => 'manual.exposure.review',
            'scope_type' => 'portfolio',
            'scope_reference' => 'PG-PORTFOLIO-01',
            'observed_value' => '250.00000000',
            'unit' => 'USD',
            'currency_code' => 'USD',
            'observed_at' => now()->toIso8601String(),
            'severity_label' => 'Management supplied',
            'description' => 'Manual observation from a test evidence source.',
        ], $maker, $request);

        try {
            DB::transaction(fn () => DB::table('risk_observations')->where('id', $observation->id)->update(['description' => 'Tampered observation']));
            $this->fail('PostgreSQL must reject changes to recorded observation facts.');
        } catch (QueryException) {
            $this->assertDatabaseHas('risk_observations', ['id' => $observation->id, 'description' => 'Manual observation from a test evidence source.']);
        }

        try {
            DB::transaction(fn () => DB::table('risk_observations')->where('id', $observation->id)->delete());
            $this->fail('PostgreSQL must retain risk observations.');
        } catch (QueryException) {
            $this->assertDatabaseHas('risk_observations', ['id' => $observation->id]);
        }

        try {
            DB::transaction(fn () => DB::table('risk_observations')->insert([
                'uuid' => (string) Str::uuid(),
                'metric_key' => 'automated.unverified',
                'scope_type' => 'platform',
                'observed_at' => now(),
                'severity_label' => 'unverified',
                'source_type' => 'automated',
                'description' => 'An unauthorised automated source label.',
                'status' => 'open',
                'created_by' => $maker->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
            $this->fail('PostgreSQL must reject observations falsely labelled as automated.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('risk_observations', ['metric_key' => 'automated.unverified']);
        }
    }

    private function user(string $email, Role $role): User
    {
        $user = User::create([
            'name' => 'PostgreSQL Risk User',
            'email' => $email,
            'password' => Hash::make('StrongPassword!234'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $user->roles()->attach($role);

        return $user;
    }
}
