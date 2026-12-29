<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TraderActivityRecord;
use App\Models\TraderMandateAssignment;
use App\Models\TraderProfile;
use App\Models\TradingMandate;
use App\Models\User;
use App\Services\TraderActivityService;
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

class TraderActivityWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, array $roles): User
    {
        $user = User::create([
            'name' => 'Trader Activity User',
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
            'trader' => $this->user('activity-trader-one@example.test', ['trader']),
            'otherTrader' => $this->user('activity-trader-two@example.test', ['trader']),
            'manager' => $this->user('activity-manager-one@example.test', ['management']),
            'reviewer' => $this->user('activity-manager-two@example.test', ['management']),
        ];
    }

    private function request(): Request
    {
        return Request::create('/trading/activity', 'POST', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_USER_AGENT' => 'PHPUnit',
        ]);
    }

    private function approvedProfile(User $trader, User $reviewer): TraderProfile
    {
        $portal = app(TraderPortalService::class);
        $profile = $portal->createProfile([
            'specialization' => 'Fixed income and macro research',
            'experience_summary' => 'Seven years of institutional research and portfolio support.',
            'strategy_description' => 'Long-only fixed income strategy with documented investment mandate.',
        ], $trader, $this->request());
        $portal->submitProfile($profile->uuid, $trader, $this->request());

        return $portal->reviewProfile($profile->uuid, 'approve', 'Independent trader profile approval.', $reviewer, $this->request());
    }

    private function approvedMandate(User $maker, User $reviewer): TradingMandate
    {
        $portal = app(TraderPortalService::class);
        $mandate = $portal->createMandate([
            'mandate_code' => 'ACTIVITY-FI-01',
            'name' => 'Fixed income activity mandate',
            'description' => 'Approved fixed income mandate for manual activity reporting.',
            'strategy_reference' => 'STRAT-FI-ACT-01',
            'permitted_instruments' => ['Government Bonds', 'Treasury Bills'],
            'effective_from' => now()->subMonth()->toDateString(),
            'effective_to' => now()->addMonths(3)->toDateString(),
        ], $maker, $this->request());
        $portal->submitMandate($mandate->uuid, $maker, $this->request());

        return $portal->reviewMandate($mandate->uuid, 'approve', 'Independent mandate approval.', $reviewer, $this->request());
    }

    private function activeAssignment(TraderProfile $profile, TradingMandate $mandate, User $maker, User $reviewer): TraderMandateAssignment
    {
        $portal = app(TraderPortalService::class);
        $assignment = $portal->createAssignment([
            'profile_uuid' => $profile->uuid,
            'mandate_uuid' => $mandate->uuid,
            'effective_from' => now()->subWeek()->toDateString(),
            'effective_to' => now()->addMonth()->toDateString(),
        ], $maker, $this->request());
        $portal->submitAssignment($assignment->uuid, $maker, $this->request());

        return $portal->reviewAssignment($assignment->uuid, 'approve', 'Independent assignment approval.', $reviewer, $this->request());
    }

    private function activityPayload(TraderMandateAssignment $assignment): array
    {
        return [
            'assignment_uuid' => $assignment->uuid,
            'trade_date' => now()->toDateString(),
            'executed_at' => now()->format('Y-m-d H:i:s'),
            'instrument_name' => 'Federal Government Bond 2032',
            'instrument_code' => 'FGN-2032',
            'side' => 'buy',
            'quantity' => '125.12345678',
            'execution_price' => '99.87654321',
            'currency_code' => 'ngn',
            'broker_reference' => 'BRK-REF-001',
            'source_type' => 'broker_statement',
            'source_reference' => 'STATEMENT-2026-12-29-001',
            'source_note' => 'Manually transcribed from the broker statement for independent source review.',
        ];
    }

    private function record(TraderMandateAssignment $assignment, User $trader): TraderActivityRecord
    {
        return app(TraderActivityService::class)->create($this->activityPayload($assignment), $trader, $this->request());
    }

    public function test_activity_is_linked_to_an_active_assignment_and_preserves_exact_decimals(): void
    {
        $actors = $this->actors();
        $profile = $this->approvedProfile($actors['trader'], $actors['reviewer']);
        $mandate = $this->approvedMandate($actors['manager'], $actors['reviewer']);
        $assignment = $this->activeAssignment($profile, $mandate, $actors['manager'], $actors['reviewer']);

        $record = $this->record($assignment, $actors['trader']);

        $this->assertSame('draft', $record->status);
        $this->assertSame('125.12345678', $record->quantity);
        $this->assertSame('99.87654321', $record->execution_price);
        $this->assertSame('NGN', $record->currency_code);
        $this->assertSame($profile->id, $record->trader_profile_id);
        $this->assertSame($mandate->id, $record->trading_mandate_id);
    }

    public function test_activity_requires_own_approved_profile_and_assignment(): void
    {
        $actors = $this->actors();
        $ownProfile = $this->approvedProfile($actors['trader'], $actors['reviewer']);
        $otherProfile = $this->approvedProfile($actors['otherTrader'], $actors['reviewer']);
        $mandate = $this->approvedMandate($actors['manager'], $actors['reviewer']);
        $otherAssignment = $this->activeAssignment($otherProfile, $mandate, $actors['manager'], $actors['reviewer']);
        $payload = $this->activityPayload($otherAssignment);

        $this->expectException(HttpException::class);
        app(TraderActivityService::class)->create($payload, $actors['trader'], $this->request());
    }

    public function test_activity_requires_trade_date_within_assignment_period(): void
    {
        $actors = $this->actors();
        $profile = $this->approvedProfile($actors['trader'], $actors['reviewer']);
        $mandate = $this->approvedMandate($actors['manager'], $actors['reviewer']);
        $assignment = $this->activeAssignment($profile, $mandate, $actors['manager'], $actors['reviewer']);
        $payload = $this->activityPayload($assignment);
        $payload['trade_date'] = now()->addMonths(2)->toDateString();

        $this->expectException(HttpException::class);
        app(TraderActivityService::class)->create($payload, $actors['trader'], $this->request());
    }

    public function test_activity_requires_independent_review_and_submitted_record_is_immutable(): void
    {
        $actors = $this->actors();
        $profile = $this->approvedProfile($actors['trader'], $actors['reviewer']);
        $mandate = $this->approvedMandate($actors['manager'], $actors['reviewer']);
        $assignment = $this->activeAssignment($profile, $mandate, $actors['manager'], $actors['reviewer']);
        $record = $this->record($assignment, $actors['trader']);
        $service = app(TraderActivityService::class);
        $submitted = $service->submit($record->uuid, $actors['trader'], $this->request());
        $this->assertSame('in_review', $submitted->status);

        $actors['trader']->roles()->attach(Role::where('slug', 'management')->firstOrFail());
        try {
            $service->review($record->uuid, 'verify', 'Trader must not verify own activity.', $actors['trader'], $this->request());
            $this->fail('Activity maker must not verify own activity.');
        } catch (HttpException) {
            $this->assertSame('in_review', $record->fresh()->status);
        }

        $verified = $service->review($record->uuid, 'verify', 'Source reference reviewed independently.', $actors['reviewer'], $this->request());
        $this->assertSame('verified', $verified->status);
        $this->assertSame($actors['reviewer']->id, $verified->reviewed_by);
    }

    public function test_trader_activity_page_only_discloses_own_records(): void
    {
        $actors = $this->actors();
        $ownProfile = $this->approvedProfile($actors['trader'], $actors['reviewer']);
        $otherProfile = $this->approvedProfile($actors['otherTrader'], $actors['reviewer']);
        $mandate = $this->approvedMandate($actors['manager'], $actors['reviewer']);
        $ownAssignment = $this->activeAssignment($ownProfile, $mandate, $actors['manager'], $actors['reviewer']);
        $otherAssignment = $this->activeAssignment($otherProfile, $mandate, $actors['manager'], $actors['reviewer']);
        $ownRecord = $this->record($ownAssignment, $actors['trader']);
        $this->record($otherAssignment, $actors['otherTrader']);

        $actors['trader']->forceFill([
            'two_factor_secret' => Crypt::encryptString('test-secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->actingAs($actors['trader'])->get('/trading/activity')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Portals/TraderActivity')
                ->has('ownRecords', 1)
                ->where('ownRecords.0.uuid', $ownRecord->uuid)
                ->has('managementRecords', 0)
                ->has('summary', 0)
            );
    }

    public function test_management_activity_summary_is_currency_separated_and_review_permission_is_distinct(): void
    {
        $actors = $this->actors();
        $profile = $this->approvedProfile($actors['trader'], $actors['reviewer']);
        $mandate = $this->approvedMandate($actors['manager'], $actors['reviewer']);
        $assignment = $this->activeAssignment($profile, $mandate, $actors['manager'], $actors['reviewer']);
        $record = $this->record($assignment, $actors['trader']);
        app(TraderActivityService::class)->submit($record->uuid, $actors['trader'], $this->request());

        $actors['manager']->forceFill([
            'two_factor_secret' => Crypt::encryptString('test-secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->actingAs($actors['manager'])->get('/trading/activity')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Portals/TraderActivity')
                ->has('managementRecords', 1)
                ->where('managementRecords.0.uuid', $record->uuid)
                ->has('summary', 1)
                ->where('summary.0.currency_code', 'NGN')
                ->where('summary.0.status', 'in_review')
            );
    }

    public function test_postgres_rejects_direct_mutation_after_submission(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL-only trader activity guard.');
        }

        $actors = $this->actors();
        $profile = $this->approvedProfile($actors['trader'], $actors['reviewer']);
        $mandate = $this->approvedMandate($actors['manager'], $actors['reviewer']);
        $assignment = $this->activeAssignment($profile, $mandate, $actors['manager'], $actors['reviewer']);
        $record = $this->record($assignment, $actors['trader']);
        app(TraderActivityService::class)->submit($record->uuid, $actors['trader'], $this->request());

        try {
            DB::transaction(fn () => DB::table('trader_activity_records')->where('id', $record->id)->update(['quantity' => '999.00000000']));
            $this->fail('PostgreSQL must reject direct mutation of submitted activity.');
        } catch (QueryException) {
            $this->assertDatabaseHas('trader_activity_records', ['id' => $record->id, 'quantity' => '125.12345678', 'status' => 'in_review']);
        }
    }
}
