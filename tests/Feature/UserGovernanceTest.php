<?php

namespace Tests\Feature;

use App\Models\GovernanceRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserGovernanceTest extends TestCase
{
    use RefreshDatabase;

    private function privilegedUser(string $email, bool $superAdmin = true): User
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::create([
            'name' => 'Governance Operator',
            'email' => $email,
            'password' => Hash::make('StrongPassword!234'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        if ($superAdmin) {
            $user->roles()->attach(Role::where('slug', 'super-admin')->first());
        } else {
            $role = Role::firstOrCreate(['slug' => 'governance-operator'], ['name' => 'Governance Operator', 'is_system' => true]);
            $role->permissions()->sync(Permission::whereIn('slug', ['users.manage', 'roles.manage'])->pluck('id'));
            $user->roles()->attach($role);
        }

        $user->forceFill([
            'two_factor_secret' => Crypt::encryptString('test-secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user;
    }

    public function test_account_change_requires_independent_approval_and_writes_audit_records(): void
    {
        $requester = $this->privilegedUser('requester@example.test');
        $reviewer = $this->privilegedUser('reviewer@example.test');
        $subject = User::create([
            'name' => 'Staff Member',
            'email' => 'staff@example.test',
            'password' => Hash::make('StrongPassword!234'),
            'status' => 'active',
        ]);

        $this->actingAs($requester)->post('/management/admin/users/'.$subject->id.'/requests', [
            'action' => 'status',
            'status' => 'suspended',
            'reason' => 'Employment access has been revoked.',
        ])->assertSessionHasNoErrors();

        $change = GovernanceRequest::firstOrFail();
        $this->assertSame('pending', $change->status);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'governance.requested.status',
            'subject_id' => $subject->id,
        ]);

        $this->actingAs($requester)->post('/management/admin/requests/'.$change->id.'/review', [
            'decision' => 'approve',
            'review_note' => 'Reviewed and confirmed.',
        ])->assertForbidden();

        $this->actingAs($reviewer)->post('/management/admin/requests/'.$change->id.'/review', [
            'decision' => 'approve',
            'review_note' => 'Reviewed and confirmed.',
        ])->assertRedirect();

        $this->assertSame('suspended', $subject->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'governance.status.approved',
            'subject_id' => $subject->id,
        ]);
    }

    public function test_administrator_cannot_request_a_change_to_own_account(): void
    {
        $admin = $this->privilegedUser('self@example.test');

        $this->actingAs($admin)->post('/management/admin/users/'.$admin->id.'/requests', [
            'action' => 'status',
            'status' => 'suspended',
            'reason' => 'Attempt to suspend my own account.',
        ])->assertStatus(422);

        $this->assertDatabaseCount('governance_requests', 0);
    }

    public function test_last_active_super_administrator_cannot_be_suspended(): void
    {
        $requester = $this->privilegedUser('operator1@example.test', false);
        $reviewer = $this->privilegedUser('operator2@example.test', false);
        $lastAdmin = User::create([
            'name' => 'Last Admin',
            'email' => 'last@example.test',
            'password' => Hash::make('StrongPassword!234'),
            'status' => 'active',
        ]);
        $lastAdmin->roles()->attach(Role::where('slug', 'super-admin')->first());

        $this->actingAs($requester)->post('/management/admin/users/'.$lastAdmin->id.'/requests', [
            'action' => 'status',
            'status' => 'suspended',
            'reason' => 'Access review requires suspension.',
        ])->assertSessionHasNoErrors();

        $change = GovernanceRequest::firstOrFail();

        $this->actingAs($reviewer)->post('/management/admin/requests/'.$change->id.'/review', [
            'decision' => 'approve',
            'review_note' => 'Confirmed by independent reviewer.',
        ])->assertStatus(422);

        $this->assertSame('active', $lastAdmin->fresh()->status);
    }
}
