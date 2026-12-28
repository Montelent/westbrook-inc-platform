<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TraderMandateAssignment;
use App\Models\TraderProfile;
use App\Models\TradingMandate;
use App\Models\User;
use App\Services\TraderPortalService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TraderPortalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, array $roles): User
    {
        $user = User::create([
            'name' => 'Trader Portal User',
            'email' => $email,
            'password' => Hash::make('StrongPassword!234'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        foreach ($roles as $slug) {
            $user->roles()->attach(Role::where('slug', $slug)->firstOrFail());
        }

        return $user;
    }

    private function actors(): array
    {
        $this->seed(RolePermissionSeeder::class);

        return [
            'trader' => $this->user('trader-one@example.test', ['trader']),
            'otherTrader' => $this->user('trader-two@example.test', ['trader']),
            'manager' => $this->user('manager-one@example.test', ['management']),
            'reviewer' => $this->user('manager-two@example.test', ['management']),
        ];
    }

    private function request(): Request
    {
        return Request::create('/trading', 'POST', [], [], [], ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'PHPUnit']);
    }

    private function profilePayload(): array
    {
        return [
            'specialization' => 'Fixed income and macro research',
            'experience_summary' => 'Seven years of institutional research and portfolio support.',
            'strategy_description' => 'Long-only fixed income strategy with documented investment mandate.',
        ];
    }

    private function approvedProfile(User $trader, User $reviewer): TraderProfile
    {
        $service = app(TraderPortalService::class);
        $profile = $service->createProfile($this->profilePayload(), $trader, $this->request());
        $service->submitProfile($profile->uuid, $trader, $this->request());

        return $service->reviewProfile($profile->uuid, 'approve', 'Management approved trader profile.', $reviewer, $this->request());
    }

    private function approvedMandate(User $maker, User $reviewer, string $code = 'FI-MANDATE-01'): TradingMandate
    {
        $service = app(TraderPortalService::class);
        $mandate = $service->createMandate([
            'mandate_code' => $code,
            'name' => 'Fixed income mandate',
            'description' => 'Approved fixed income mandate for controlled trader assignment.',
            'strategy_reference' => 'STRAT-FI-001',
            'permitted_instruments' => ['Government Bonds', 'Treasury Bills'],
            'effective_from' => now()->subDay()->toDateString(),
            'effective_to' => now()->addMonths(3)->toDateString(),
        ], $maker, $this->request());
        $service->submitMandate($mandate->uuid, $maker, $this->request());

        return $service->reviewMandate($mandate->uuid, 'approve', 'Independent mandate approval completed.', $reviewer, $this->request());
    }

    private function activeAssignment(TraderProfile $profile, TradingMandate $mandate, User $maker, User $reviewer): TraderMandateAssignment
    {
        $service = app(TraderPortalService::class);
        $assignment = $service->createAssignment([
            'profile_uuid' => $profile->uuid,
            'mandate_uuid' => $mandate->uuid,
            'effective_from' => now()->toDateString(),
            'effective_to' => now()->addMonth()->toDateString(),
        ], $maker, $this->request());
        $service->submitAssignment($assignment->uuid, $maker, $this->request());

        return $service->reviewAssignment($assignment->uuid, 'approve', 'Independent mandate assignment approval.', $reviewer, $this->request());
    }

    public function test_trader_profile_requires_independent_review_and_rejected_profile_can_be_revised(): void
    {
        $actors = $this->actors();
        $service = app(TraderPortalService::class);
        $profile = $service->createProfile($this->profilePayload(), $actors['trader'], $this->request());
        $service->submitProfile($profile->uuid, $actors['trader'], $this->request());
        $rejected = $service->reviewProfile($profile->uuid, 'reject', 'Please clarify the strategy governance.', $actors['reviewer'], $this->request());

        $this->assertSame('rejected', $rejected->status);
        $revision = $service->reviseRejectedProfile($profile->uuid, [
            ...$this->profilePayload(),
            'specialization' => 'Fixed income, macro and sovereign research',
        ], 'Updated specialisation and strategy details.', $actors['trader'], $this->request());
        $this->assertSame('draft', $revision->status);
        $this->assertSame($profile->trader_code, $revision->trader_code);
        $this->assertSame($actors['trader']->id, $revision->updated_by);
    }

    public function test_profile_maker_cannot_approve_their_own_profile(): void
    {
        $actors = $this->actors();
        $actors['trader']->roles()->attach(Role::where('slug', 'management')->firstOrFail());
        $service = app(TraderPortalService::class);
        $profile = $service->createProfile($this->profilePayload(), $actors['trader'], $this->request());
        $service->submitProfile($profile->uuid, $actors['trader'], $this->request());

        $this->expectException(HttpException::class);
        $service->reviewProfile($profile->uuid, 'approve', 'Self approval must not be permitted.', $actors['trader'], $this->request());
    }

    public function test_mandates_and_assignments_require_independent_approval_and_valid_dependencies(): void
    {
        $actors = $this->actors();
        $profile = $this->approvedProfile($actors['trader'], $actors['reviewer']);
        $mandate = $this->approvedMandate($actors['manager'], $actors['reviewer']);
        $service = app(TraderPortalService::class);
        $assignment = $service->createAssignment([
            'profile_uuid' => $profile->uuid,
            'mandate_uuid' => $mandate->uuid,
            'effective_from' => now()->toDateString(),
            'effective_to' => now()->addMonth()->toDateString(),
        ], $actors['manager'], $this->request());
        $service->submitAssignment($assignment->uuid, $actors['manager'], $this->request());

        $this->expectException(HttpException::class);
        $service->reviewAssignment($assignment->uuid, 'approve', 'Maker cannot approve assignment.', $actors['manager'], $this->request());
    }

    public function test_active_assignment_cannot_overlap_for_the_same_trader_and_mandate(): void
    {
        $actors = $this->actors();
        $profile = $this->approvedProfile($actors['trader'], $actors['reviewer']);
        $mandate = $this->approvedMandate($actors['manager'], $actors['reviewer']);
        $service = app(TraderPortalService::class);
        $this->activeAssignment($profile, $mandate, $actors['manager'], $actors['reviewer']);

        $second = $service->createAssignment([
            'profile_uuid' => $profile->uuid,
            'mandate_uuid' => $mandate->uuid,
            'effective_from' => now()->addDays(5)->toDateString(),
            'effective_to' => now()->addMonths(2)->toDateString(),
        ], $actors['manager'], $this->request());
        $service->submitAssignment($second->uuid, $actors['manager'], $this->request());

        $this->expectException(HttpException::class);
        $service->reviewAssignment($second->uuid, 'approve', 'Overlapping mandate assignment is prohibited.', $actors['reviewer'], $this->request());
    }

    public function test_trader_can_only_see_own_profile_and_active_mandate_assignments(): void
    {
        $actors = $this->actors();
        $ownProfile = $this->approvedProfile($actors['trader'], $actors['reviewer']);
        $otherProfile = $this->approvedProfile($actors['otherTrader'], $actors['reviewer']);
        $mandate = $this->approvedMandate($actors['manager'], $actors['reviewer']);
        $ownAssignment = $this->activeAssignment($ownProfile, $mandate, $actors['manager'], $actors['reviewer']);
        $this->activeAssignment($otherProfile, $mandate, $actors['manager'], $actors['reviewer']);

        $actors['trader']->forceFill([
            'two_factor_secret' => Crypt::encryptString('test-secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->actingAs($actors['trader'])->get('/trading')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Portals/Trading')
                ->where('profile.uuid', $ownProfile->uuid)
                ->has('myAssignments', 1)
                ->where('myAssignments.0.uuid', $ownAssignment->uuid)
                ->has('managementProfiles', 0)
                ->has('managementAssignments', 0)
            );
    }

    public function test_trader_role_has_no_investor_portfolio_or_order_execution_permissions(): void
    {
        $actors = $this->actors();
        $this->assertTrue($actors['trader']->hasPermissionTo('trading.profile.create.own'));
        $this->assertTrue($actors['trader']->hasPermissionTo('trading.mandates.read.own'));
        $this->assertFalse($actors['trader']->hasPermissionTo('investor.portfolio.read'));
        $this->assertFalse($actors['trader']->hasPermissionTo('trading.orders.create'));
        $this->assertFalse($actors['trader']->hasPermissionTo('trading.orders.approve'));
    }


    public function test_draft_profiles_mandates_and_assignments_are_editable_only_by_their_makers(): void
    {
        $actors = $this->actors();
        $service = app(TraderPortalService::class);

        $profile = $service->createProfile($this->profilePayload(), $actors['trader'], $this->request());
        try {
            $service->updateDraftProfile($profile->uuid, $this->profilePayload(), 'Update profile draft details.', $actors['otherTrader'], $this->request());
            $this->fail('A different trader cannot edit this profile draft.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $updatedProfile = $service->updateDraftProfile($profile->uuid, [
            ...$this->profilePayload(),
            'specialization' => 'Sovereign debt and rates research',
        ], 'Corrected profile specialisation.', $actors['trader'], $this->request());
        $this->assertSame('Sovereign debt and rates research', $updatedProfile->specialization);

        $mandate = $service->createMandate([
            'mandate_code' => 'DRAFT-FI-01',
            'name' => 'Draft mandate',
            'description' => 'Draft mandate description for controlled editing.',
            'permitted_instruments' => ['Bonds'],
            'effective_from' => now()->toDateString(),
        ], $actors['manager'], $this->request());
        try {
            $service->updateDraftMandate($mandate->uuid, [
                'name' => 'Changed by another maker',
                'description' => 'This change must be denied for another maker.',
                'permitted_instruments' => ['Bonds'],
                'effective_from' => now()->toDateString(),
            ], 'Attempted external draft edit.', $actors['reviewer'], $this->request());
            $this->fail('A different manager cannot edit this mandate draft.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $updatedMandate = $service->updateDraftMandate($mandate->uuid, [
            'name' => 'Corrected draft mandate',
            'description' => 'Updated mandate description for controlled approval.',
            'permitted_instruments' => ['Bonds', 'Treasury Bills'],
            'effective_from' => now()->toDateString(),
        ], 'Corrected permitted instruments.', $actors['manager'], $this->request());
        $this->assertSame('Corrected draft mandate', $updatedMandate->name);

        $approvedProfile = $this->approvedProfile($actors['otherTrader'], $actors['reviewer']);
        $approvedMandate = $this->approvedMandate($actors['manager'], $actors['reviewer'], 'DRAFT-ASSIGN-01');
        $assignment = $service->createAssignment([
            'profile_uuid' => $approvedProfile->uuid,
            'mandate_uuid' => $approvedMandate->uuid,
            'effective_from' => now()->toDateString(),
            'effective_to' => now()->addMonth()->toDateString(),
        ], $actors['manager'], $this->request());
        $updatedAssignment = $service->updateDraftAssignment($assignment->uuid, [
            'profile_uuid' => $approvedProfile->uuid,
            'mandate_uuid' => $approvedMandate->uuid,
            'effective_from' => now()->addDay()->toDateString(),
            'effective_to' => now()->addMonth()->toDateString(),
        ], 'Corrected assignment effective dates.', $actors['manager'], $this->request());
        $this->assertSame(now()->addDay()->toDateString(), $updatedAssignment->effective_from->toDateString());
    }

    public function test_postgres_protects_approved_trader_and_mandate_records(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL-only trader portal guards.');
        }

        $actors = $this->actors();
        $profile = $this->approvedProfile($actors['trader'], $actors['reviewer']);
        $mandate = $this->approvedMandate($actors['manager'], $actors['reviewer']);
        try {
            DB::transaction(fn () => DB::table('trader_profiles')->where('id', $profile->id)->update(['specialization' => 'Direct SQL tampering']));
            $this->fail('PostgreSQL must reject direct approved trader profile mutation.');
        } catch (QueryException) {
            $this->assertDatabaseHas('trader_profiles', ['id' => $profile->id, 'specialization' => 'Fixed income and macro research']);
        }
        try {
            DB::transaction(fn () => DB::table('trading_mandates')->where('id', $mandate->id)->update(['name' => 'Direct SQL tampering']));
            $this->fail('PostgreSQL must reject direct approved mandate mutation.');
        } catch (QueryException) {
            $this->assertDatabaseHas('trading_mandates', ['id' => $mandate->id, 'name' => 'Fixed income mandate']);
        }
    }
}
