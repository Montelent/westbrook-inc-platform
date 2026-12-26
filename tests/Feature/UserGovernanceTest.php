<?php

namespace Tests\\Feature;

use App\\Models\\GovernanceRequest;\nuse App\\Models\\Permission;
use App\\Models\\Role;
use App\\Models\\User;
use Database\\Seeders\\RolePermissionSeeder;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\Crypt;
use Illuminate\\Support\\Facades\\Hash;
use Tests\\TestCase;

class UserGovernanceTest extends TestCase
{
    use RefreshDatabase;

    private function administrator(string $email): User
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::create(['name' => 'Administrator', 'email' => $email, 'password' => Hash::make('StrongPassword!234'), 'status' => 'active', 'email_verified_at' => now()]);
        $user->roles()->attach(Role::where('slug', 'super-admin')->first());
        $user->forceFill(['two_factor_secret' => Crypt::encryptString('test-secret'), 'two_factor_confirmed_at' => now()])->save();

        return $user;
    }

    public function test_account_change_requires_independent_approval_and_writes_audit_records(): void
    {
        $requester = $this->administrator('requester@example.test');
        $reviewer = $this->administrator('reviewer@example.test');
        $subject = User::create(['name' => 'Staff Member', 'email' => 'staff@example.test', 'password' => Hash::make('StrongPassword!234'), 'status' => 'active']);

        $this->actingAs($requester)->post('/management/admin/users/'.$subject->id.'/requests', [
            'action' => 'status', 'status' => 'suspended', 'reason' => 'Employment access has been revoked.',
        ])->assertSessionHasNoErrors();

        $change = GovernanceRequest::firstOrFail();
        $this->assertSame('pending', $change->status);
        $this->assertDatabaseHas('audit_logs', ['event' => 'governance.requested.status', 'subject_id' => $subject->id]);

        $this->actingAs($requester)->post('/management/admin/requests/'.$change->id.'/review', [
            'decision' => 'approve', 'review_note' => 'Reviewed and confirmed.',
        ])->assertForbidden();

        $this->actingAs($reviewer)->post('/management/admin/requests/'.$change->id.'/review', [
            'decision' => 'approve', 'review_note' => 'Reviewed and confirmed.',
        ])->assertRedirect();

        $this->assertSame('suspended', $subject->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['event' => 'governance.status.approved', 'subject_id' => $subject->id]);
    }

    public function test_administrator_cannot_request_a_change_to_own_account(): void
    {
        $admin = $this->administrator('self@example.test');
        $this->actingAs($admin)->post('/management/admin/users/'.$admin->id.'/requests', [
            'action' => 'status', 'status' => 'suspended', 'reason' => 'Attempt to suspend my own account.',
        ])->assertStatus(422);

        $this->assertDatabaseCount('governance_requests', 0);
    }

    public function test_last_active_super_administrator_cannot_be_suspended(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $operatorRole = Role::create(['name' => 'Governance Operator', 'slug' => 'governance-operator', 'is_system' => true]);
        $operatorRole->permissions()->sync(Permission::whereIn('slug', ['users.manage', 'roles.manage'])->pluck('id'));

        $requester = User::create(['name' => 'Requester', 'email' => 'operator1@example.test', 'password' => Hash::make('StrongPassword!234'), 'status' => 'active', 'email_verified_at' => now()]);
        $requester->roles()->attach($operatorRole);
        $requester->forceFill(['two_factor_secret' => Crypt::encryptString('test-secret'), 'two_factor_confirmed_at' => now()])->save();

        $reviewer = User::create(['name' => 'Reviewer', 'email' => 'operator2@example.test', 'password' => Hash::make('StrongPassword!234'), 'status' => 'active', 'email_verified_at' => now()]);
        $reviewer->roles()->attach($operatorRole);
        $reviewer->forceFill(['two_factor_secret' => Crypt::encryptString('test-secret'), 'two_factor_confirmed_at' => now()])->save();

        $lastAdmin = User::create(['name' => 'Last Admin', 'email' => 'last@example.test', 'password' => Hash::make('StrongPassword!234'), 'status' => 'active']);
        $lastAdmin->roles()->attach(Role::where('slug', 'super-admin')->first());

        $this->actingAs($requester)->post('/management/admin/users/'.$lastAdmin->id.'/requests', [
            'action' => 'status', 'status' => 'suspended', 'reason' => 'Access review requires suspension.',
        ])->assertSessionHasNoErrors();

        $change = GovernanceRequest::firstOrFail();
        $this->actingAs($reviewer)->post('/management/admin/requests/'.$change->id.'/review', [
            'decision' => 'approve', 'review_note' => 'Confirmed by independent reviewer.',
        ])->assertStatus(422);

        $this->assertSame('active', $lastAdmin->fresh()->status);
    }

namespace Tests\\Feature;

use App\\Models\\GovernanceRequest;\nuse App\\Models\\Permission;
use App\\Models\\Role;
use App\\Models\\User;
use Database\\Seeders\\RolePermissionSeeder;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\Crypt;
use Illuminate\\Support\\Facades\\Hash;
use Tests\\TestCase;

class UserGovernanceTest extends TestCase
{
    use RefreshDatabase;

    private function administrator(string $email): User
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::create(['name' => 'Administrator', 'email' => $email, 'password' => Hash::make('StrongPassword!234'), 'status' => 'active', 'email_verified_at' => now()]);
        $user->roles()->attach(Role::where('slug', 'super-admin')->first());
        $user->forceFill(['two_factor_secret' => Crypt::encryptString('test-secret'), 'two_factor_confirmed_at' => now()])->save();

        return $user;
    }

    public function test_account_change_requires_independent_approval_and_writes_audit_records(): void
    {
        $requester = $this->administrator('requester@example.test');
        $reviewer = $this->administrator('reviewer@example.test');
        $subject = User::create(['name' => 'Staff Member', 'email' => 'staff@example.test', 'password' => Hash::make('StrongPassword!234'), 'status' => 'active']);

        $this->actingAs($requester)->post('/management/admin/users/'.$subject->id.'/requests', [
            'action' => 'status', 'status' => 'suspended', 'reason' => 'Employment access has been revoked.',
        ])->assertSessionHasNoErrors();

        $change = GovernanceRequest::firstOrFail();
        $this->assertSame('pending', $change->status);
        $this->assertDatabaseHas('audit_logs', ['event' => 'governance.requested.status', 'subject_id' => $subject->id]);

        $this->actingAs($requester)->post('/management/admin/requests/'.$change->id.'/review', [
            'decision' => 'approve', 'review_note' => 'Reviewed and confirmed.',
        ])->assertForbidden();

        $this->actingAs($reviewer)->post('/management/admin/requests/'.$change->id.'/review', [
            'decision' => 'approve', 'review_note' => 'Reviewed and confirmed.',
        ])->assertRedirect();

        $this->assertSame('suspended', $subject->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['event' => 'governance.status.approved', 'subject_id' => $subject->id]);
    }

    public function test_administrator_cannot_request_a_change_to_own_account(): void
    {
        $admin = $this->administrator('self@example.test');
        $this->actingAs($admin)->post('/management/admin/users/'.$admin->id.'/requests', [
            'action' => 'status', 'status' => 'suspended', 'reason' => 'Attempt to suspend my own account.',
        ])->assertStatus(422);

        $this->assertDatabaseCount('governance_requests', 0);
    }

    public function test_last_active_super_administrator_cannot_be_suspended(): void
    {
        $requester = $this->administrator('first@example.test');
        $reviewer = $this->administrator('second@example.test');
        $lastAdmin = User::create(['name' => 'Last Admin', 'email' => 'last@example.test', 'password' => Hash::make('StrongPassword!234'), 'status' => 'active']);
        $lastAdmin->roles()->attach(Role::where('slug', 'super-admin')->first());

        $this->actingAs($requester)->post('/management/admin/users/'.$lastAdmin->id.'/requests', [
            'action' => 'status', 'status' => 'suspended', 'reason' => 'Access review requires suspension.',
        ])->assertSessionHasNoErrors();

        $change = GovernanceRequest::firstOrFail();
        $this->actingAs($reviewer)->post('/management/admin/requests/'.$change->id.'/review', [
            'decision' => 'approve', 'review_note' => 'Confirmed by independent reviewer.',
        ])->assertStatus(422);

        $this->assertSame('active', $lastAdmin->fresh()->status);
    }
}
