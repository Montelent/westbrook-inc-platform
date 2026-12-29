<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthenticationAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_is_available_but_public_registration_is_not(): void
    {
        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
        $this->get('/register')->assertNotFound();
    }

    public function test_suspended_accounts_cannot_authenticate(): void
    {
        User::create(['name' => 'Suspended User', 'email' => 'suspended@example.test', 'password' => Hash::make('StrongPassword!234'), 'status' => 'suspended']);
        $this->post('/login', ['email' => 'suspended@example.test', 'password' => 'StrongPassword!234'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_active_unverified_account_is_sent_to_email_verification(): void
    {
        User::create(['name' => 'Active User', 'email' => 'active@example.test', 'password' => Hash::make('StrongPassword!234'), 'status' => 'active']);
        $this->post('/login', ['email' => 'active@example.test', 'password' => 'StrongPassword!234'])->assertRedirect('/dashboard');
        $this->assertAuthenticated();
        $this->get('/dashboard')->assertRedirect('/email/verify');
    }

    public function test_role_permissions_are_enforced_by_gates(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::create(['name' => 'Investor User', 'email' => 'investor@example.test', 'password' => Hash::make('StrongPassword!234'), 'status' => 'active', 'email_verified_at' => now()]);
        $user->roles()->attach(Role::where('slug', 'investor')->first());
        $this->assertTrue($user->hasPermissionTo('investor.portal.access'));
        $this->assertFalse($user->hasPermissionTo('finance.access'));
        $this->assertTrue($user->can('investor.portal.access'));
        $this->assertFalse($user->can('finance.access'));
    }

    public function test_privileged_routes_require_confirmed_two_factor_authentication(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::create(['name' => 'Management User', 'email' => 'management@example.test', 'password' => Hash::make('StrongPassword!234'), 'status' => 'active', 'email_verified_at' => now()]);
        $user->roles()->attach(Role::where('slug', 'management')->first());
        $this->actingAs($user)->get('/management')->assertRedirect('/settings/security');
    }

    public function test_investor_accounts_must_confirm_two_factor_authentication(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::create(['name' => 'Investor User', 'email' => 'investor-mfa@example.test', 'password' => Hash::make('StrongPassword!234'), 'status' => 'active', 'email_verified_at' => now()]);
        $user->roles()->attach(Role::where('slug', 'investor')->first());
        $this->actingAs($user)->get('/investor')->assertRedirect('/settings/security');
    }

    public function test_investor_role_cannot_access_staff_finance_workspace(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::create(['name' => 'Investor User', 'email' => 'investor2@example.test', 'password' => Hash::make('StrongPassword!234'), 'status' => 'active', 'email_verified_at' => now()]);
        $user->roles()->attach(Role::where('slug', 'investor')->first());
        $user->forceFill([
            'two_factor_secret' => Crypt::encryptString('test-secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();
        $this->actingAs($user)->get('/finance')->assertForbidden();
    }
}
