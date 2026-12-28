<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Role;
use App\Models\User;
use App\Services\RiskManagementService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class RiskManagementTest extends TestCase
{
    use RefreshDatabase;

    private function setUpRiskUsers(): array
    {
        $this->seed(RolePermissionSeeder::class);
        $role = Role::where('slug', 'risk-officer')->firstOrFail();
        $maker = $this->user('risk-maker@example.test', $role);
        $reviewer = $this->user('risk-reviewer@example.test', $role);
        Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'minor_units' => 2, 'is_active' => true]);

        return compact('maker', 'reviewer');
    }

    private function user(string $email, Role $role): User
    {
        $user = User::create([
            'name' => 'Risk Officer',
            'email' => $email,
            'password' => Hash::make('StrongPassword!234'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $user->roles()->attach($role);

        return $user;
    }

    private function request(): Request
    {
        return Request::create('/risk', 'POST', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_USER_AGENT' => 'PHPUnit',
        ]);
    }

    private function limitPayload(array $overrides = []): array
    {
        return array_merge([
            'metric_key' => 'portfolio.drawdown',
            'scope_type' => 'platform',
            'threshold_value' => '12.50000000',
            'unit' => 'percent',
            'effective_from' => now()->toDateString(),
            'rationale' => 'Approved risk policy threshold supplied by management.',
            'policy_reference' => 'RISK-POLICY-01',
        ], $overrides);
    }

    public function test_risk_limit_requires_independent_review_and_approved_terms_are_immutable(): void
    {
        $users = $this->setUpRiskUsers();
        $service = app(RiskManagementService::class);
        $draft = $service->createLimit($this->limitPayload(), $users['maker'], $this->request());

        $this->assertSame('draft', $draft->status);
        $this->assertDatabaseHas('audit_logs', ['event' => 'risk.limit.created']);
        $service->submitLimit($draft->uuid, $users['maker'], $this->request());

        try {
            $service->reviewLimit($draft->uuid, 'approve', 'Independent policy review completed.', $users['maker'], $this->request());
            $this->fail('A risk limit maker must not approve their own submission.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $approved = $service->reviewLimit($draft->uuid, 'approve', 'Independent policy review completed.', $users['reviewer'], $this->request());
        $this->assertSame('approved', $approved->status);
        $this->assertSame($users['reviewer']->id, $approved->reviewed_by);
        $this->assertDatabaseHas('audit_logs', ['event' => 'risk.limit.approved']);

        $this->expectException(LogicException::class);
        $approved->forceFill(['threshold_value' => '99.00000000'])->save();
    }

    public function test_approved_risk_limit_can_only_be_retired_by_a_different_user(): void
    {
        $users = $this->setUpRiskUsers();
        $service = app(RiskManagementService::class);
        $draft = $service->createLimit($this->limitPayload(), $users['maker'], $this->request());
        $service->submitLimit($draft->uuid, $users['maker'], $this->request());
        $service->reviewLimit($draft->uuid, 'approve', 'Independent policy review completed.', $users['reviewer'], $this->request());

        try {
            $service->retireLimit($draft->uuid, 'Retirement reason provided by maker.', $users['maker'], $this->request());
            $this->fail('The original maker must not retire their own approved limit.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $retired = $service->retireLimit($draft->uuid, 'Policy superseded by approved revision.', $users['reviewer'], $this->request());
        $this->assertSame('retired', $retired->status);
        $this->assertNotNull($retired->retired_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'risk.limit.retired']);
    }

    public function test_approved_limit_revision_creates_a_new_draft_without_changing_parent(): void
    {
        $users = $this->setUpRiskUsers();
        $service = app(RiskManagementService::class);
        $draft = $service->createLimit($this->limitPayload(), $users['maker'], $this->request());
        $service->submitLimit($draft->uuid, $users['maker'], $this->request());
        $approved = $service->reviewLimit($draft->uuid, 'approve', 'Independent policy review completed.', $users['reviewer'], $this->request());

        $revision = $service->createLimit($this->limitPayload([
            'threshold_value' => '15.00000000',
            'rationale' => 'Revised threshold submitted for independent approval.',
            'revision_of_id' => $approved->id,
        ]), $users['maker'], $this->request());

        $this->assertSame('draft', $revision->status);
        $this->assertSame($approved->id, $revision->revision_of_id);
        $this->assertSame('approved', $approved->fresh()->status);
        $this->assertSame('12.50000000', $approved->fresh()->threshold_value);
    }

    public function test_manual_observation_is_attributed_and_requires_independent_review(): void
    {
        $users = $this->setUpRiskUsers();
        $service = app(RiskManagementService::class);
        $observation = $service->createObservation([
            'metric_key' => 'manual.exposure.review',
            'scope_type' => 'portfolio',
            'scope_reference' => 'PORTFOLIO-TEST-01',
            'observed_value' => '250.00000000',
            'unit' => 'USD',
            'currency_code' => 'USD',
            'observed_at' => now()->toIso8601String(),
            'severity_label' => 'Management supplied',
            'source_reference' => 'BROKER-STATEMENT-REF',
            'description' => 'Manual observation entered from a supplied statement for independent review.',
        ], $users['maker'], $this->request());

        $this->assertSame('manual', $observation->source_type);
        $this->assertSame('open', $observation->status);
        $this->assertSame($users['maker']->id, $observation->created_by);
        $this->assertDatabaseHas('audit_logs', ['event' => 'risk.observation.created']);

        try {
            $service->reviewObservation($observation->uuid, 'under_review', 'Self-review is not permitted.', $users['maker'], $this->request());
            $this->fail('Observation author must not review their own observation.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $reviewing = $service->reviewObservation($observation->uuid, 'under_review', 'Independent review has started.', $users['reviewer'], $this->request());
        $this->assertSame('under_review', $reviewing->status);

        $resolved = $service->reviewObservation($observation->uuid, 'resolve', 'Review completed and recorded.', $users['reviewer'], $this->request());
        $this->assertSame('resolved', $resolved->status);
        $this->assertSame($users['reviewer']->id, $resolved->resolved_by);
        $this->assertDatabaseHas('audit_logs', ['event' => 'risk.observation.resolved']);

        $this->expectException(LogicException::class);
        $resolved->forceFill(['description' => 'Attempt to rewrite the original observation.'])->save();
    }

    public function test_users_without_risk_permissions_cannot_create_risk_limits(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $outsider = User::create([
            'name' => 'Unauthorised User',
            'email' => 'risk-outsider@example.test',
            'password' => Hash::make('StrongPassword!234'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        try {
            app(RiskManagementService::class)->createLimit($this->limitPayload(), $outsider, $this->request());
            $this->fail('Users without risk management permissions must be denied.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

}
