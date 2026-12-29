<?php

namespace Tests\Feature;

use App\Models\InvestorProfile;
use App\Models\Role;
use App\Models\User;
use App\Services\InvestorAccountService;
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

class InvestorAccountWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, array $roles): User
    {
        $user = User::create([
            'name' => 'Investor Account Test User',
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
            'investor' => $this->user('investor-one@example.test', ['investor']),
            'otherInvestor' => $this->user('investor-two@example.test', ['investor']),
            'manager' => $this->user('investor-manager@example.test', ['management']),
        ];
    }

    private function request(): Request
    {
        return Request::create('/investor', 'POST', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_USER_AGENT' => 'PHPUnit',
        ]);
    }

    private function payload(): array
    {
        return [
            'investor_type' => 'individual',
            'legal_name' => 'Alex Morgan',
            'organisation_name' => null,
            'country_code' => 'ng',
            'contact_phone' => '+2348012345678',
        ];
    }

    private function submittedProfile(User $investor, User $manager): InvestorProfile
    {
        $service = app(InvestorAccountService::class);
        $profile = $service->createProfile($this->payload(), $investor, $this->request());

        return $service->submit($profile->uuid, $investor, $this->request());
    }

    public function test_investor_profile_requires_independent_review_and_sends_notification(): void
    {
        $actors = $this->actors();
        $service = app(InvestorAccountService::class);
        $profile = $this->submittedProfile($actors['investor'], $actors['manager']);

        $this->assertSame('NG', $profile->country_code);
        $this->assertSame('in_review', $profile->status);
        $approved = $service->review($profile->uuid, 'approve', 'Investor profile details reviewed and accepted.', $actors['manager'], $this->request());

        $this->assertSame('approved', $approved->status);
        $this->assertSame($actors['manager']->id, $approved->reviewed_by);
        $notification = $actors['investor']->notifications()->get()->first(fn ($item) => $item->data['event_key'] === 'investor.profile.approved');
        $this->assertNotNull($notification);
        $this->assertSame('/investor', $notification->data['action_url']);
    }

    public function test_investor_cannot_review_own_profile_and_rejected_profile_can_be_revised(): void
    {
        $actors = $this->actors();
        $actors['investor']->roles()->attach(Role::where('slug', 'management')->firstOrFail());
        $service = app(InvestorAccountService::class);
        $profile = $this->submittedProfile($actors['investor'], $actors['manager']);

        try {
            $service->review($profile->uuid, 'approve', 'Self approval must be prohibited.', $actors['investor'], $this->request());
            $this->fail('An investor cannot approve their own profile.');
        } catch (HttpException) {
            $this->assertSame('in_review', $profile->fresh()->status);
        }

        $rejected = $service->review($profile->uuid, 'reject', 'Please correct the contact details supplied.', $actors['manager'], $this->request());
        $this->assertSame('rejected', $rejected->status);
        $revised = $service->updateDraft($profile->uuid, [
            ...$this->payload(),
            'legal_name' => 'Alex Morgan Updated',
        ], 'Corrected legal name and contact details.', $actors['investor'], $this->request());
        $this->assertSame('draft', $revised->status);
        $this->assertSame($profile->investor_code, $revised->investor_code);
        $this->assertSame('Alex Morgan Updated', $revised->legal_name);
    }

    public function test_investor_profiles_are_isolated_by_owner_and_management_register_is_restricted(): void
    {
        $actors = $this->actors();
        $service = app(InvestorAccountService::class);
        $profile = $service->createProfile($this->payload(), $actors['investor'], $this->request());

        $actors['investor']->forceFill([
            'two_factor_secret' => Crypt::encryptString('test-secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();
        $this->actingAs($actors['investor'])->get('/investor')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Portals/Investor')
                ->where('profile.uuid', $profile->uuid)
                ->where('permissions.create', true)
                ->where('permissions.managementRead', false)
            );

        $actors['otherInvestor']->forceFill([
            'two_factor_secret' => Crypt::encryptString('test-secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();
        $this->actingAs($actors['otherInvestor'])->get('/investor')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Portals/Investor')->where('profile', null));

        $actors['manager']->forceFill([
            'two_factor_secret' => Crypt::encryptString('test-secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();
        $this->actingAs($actors['manager'])->get('/investor')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Portals/Investor')
                ->where('permissions.managementRead', true)
                ->has('managementProfiles.data', 1)
            );
    }

    public function test_management_can_suspend_an_approved_profile_but_owner_cannot(): void
    {
        $actors = $this->actors();
        $service = app(InvestorAccountService::class);
        $profile = $this->submittedProfile($actors['investor'], $actors['manager']);
        $approved = $service->review($profile->uuid, 'approve', 'Independent review accepted the profile.', $actors['manager'], $this->request());

        $actors['investor']->roles()->attach(Role::where('slug', 'management')->firstOrFail());
        try {
            $service->suspend($approved->uuid, 'Self suspension must be denied by policy.', $actors['investor'], $this->request());
            $this->fail('An investor cannot suspend their own profile.');
        } catch (HttpException) {
            $this->assertSame('approved', $approved->fresh()->status);
        }

        $suspended = $service->suspend($approved->uuid, 'Management review requires account suspension.', $actors['manager'], $this->request());
        $this->assertSame('suspended', $suspended->status);
        $notification = $actors['investor']->notifications()->get()->first(fn ($item) => $item->data['event_key'] === 'investor.profile.suspended');
        $this->assertNotNull($notification);
        $this->assertSame('investor.profile.suspended', $notification->data['event_key']);
    }

    public function test_postgres_rejects_direct_profile_mutation_and_deletion(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL-only investor profile guards.');
        }

        $actors = $this->actors();
        $profile = app(InvestorAccountService::class)->createProfile($this->payload(), $actors['investor'], $this->request());

        try {
            DB::transaction(fn () => DB::table('investor_profiles')->where('id', $profile->id)->update(['legal_name' => 'Tampered Name']));
            $this->fail('PostgreSQL must reject direct investor profile changes.');
        } catch (QueryException) {
            $this->assertDatabaseHas('investor_profiles', ['id' => $profile->id, 'legal_name' => 'Alex Morgan']);
        }

        try {
            DB::transaction(fn () => DB::table('investor_profiles')->where('id', $profile->id)->delete());
            $this->fail('PostgreSQL must reject investor profile deletion.');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertDatabaseHas('investor_profiles', ['id' => $profile->id]);
        }
    }
}
