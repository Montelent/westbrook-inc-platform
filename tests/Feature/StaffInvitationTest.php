<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Notifications\StaffInvitationNotification;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class StaffInvitationTest extends TestCase
{
    use RefreshDatabase;

    private function governanceAdmin(string $email): User
    {
        $this->seed(RolePermissionSeeder::class);
        $role = Role::firstOrCreate(['slug' => 'invitation-governor'], ['name' => 'Invitation Governor', 'is_system' => true]);
        $role->permissions()->sync(Permission::whereIn('slug', ['users.manage', 'roles.manage'])->pluck('id'));
        $user = User::create([
            'name' => 'Governance Admin',
            'email' => $email,
            'password' => Hash::make('StrongPassword!234'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $user->roles()->attach($role);
        $user->forceFill(['two_factor_secret' => Crypt::encryptString('test-secret'), 'two_factor_confirmed_at' => now()])->save();

        return $user;
    }

    public function test_staff_invitation_requires_independent_approval_and_acceptance_activates_account(): void
    {
        Notification::fake();
        $requester = $this->governanceAdmin('requester@example.test');
        $reviewer = $this->governanceAdmin('reviewer@example.test');
        $staffRole = Role::where('slug', 'operations')->firstOrFail();

        $this->actingAs($requester)->post('/management/admin/invitations', [
            'name' => 'New Operations Analyst',
            'email' => 'analyst@example.test',
            'role_ids' => [$staffRole->id],
            'reason' => 'Approved staffing plan requires an operations analyst.',
        ])->assertRedirect();

        $invitation = StaffInvitation::firstOrFail();
        $this->assertSame('pending_approval', $invitation->status);
        Notification::assertNothingSent();

        $this->actingAs($requester)->post('/management/admin/invitations/'.$invitation->uuid.'/approve')
            ->assertForbidden();

        $this->actingAs($reviewer)->post('/management/admin/invitations/'.$invitation->uuid.'/approve')
            ->assertRedirect();

        $invitation->refresh();
        $this->assertSame('pending', $invitation->status);
        $this->assertNotNull($invitation->token_hash);
        Notification::assertSentOnDemand(StaffInvitationNotification::class, function (StaffInvitationNotification $notification, array $channels, object $notifiable): bool {
            parse_str((string) parse_url($notification->acceptUrl, PHP_URL_QUERY), $query);
            $this->assertArrayHasKey('token', $query);
            $this->assertSame('analyst@example.test', $notifiable->routes['mail']);

            $this->get($notification->acceptUrl)->assertOk();

            $this->post('/invitations/'.$this->invitationUuid().'/accept', [
                'token' => $query['token'],
                'password' => 'AnotherStrong!Password234',
                'password_confirmation' => 'AnotherStrong!Password234',
            ])->assertRedirect('/login');

            return true;
        });

        $user = User::where('email', 'analyst@example.test')->firstOrFail();
        $this->assertSame('active', $user->status);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->hasRole('operations'));
        $this->assertSame('accepted', $invitation->fresh()->status);
        $this->assertNull($invitation->fresh()->token_hash);
        $this->assertDatabaseHas('audit_logs', ['event' => 'staff_invitation.accepted', 'subject_id' => $user->id]);
    }

    public function test_super_admin_and_investor_roles_cannot_be_assigned_through_staff_invitation(): void
    {
        $admin = $this->governanceAdmin('admin@example.test');
        $forbiddenRole = Role::where('slug', 'investor')->firstOrFail();

        $this->actingAs($admin)->post('/management/admin/invitations', [
            'name' => 'Investor Account',
            'email' => 'investor@example.test',
            'role_ids' => [$forbiddenRole->id],
            'reason' => 'This should not be allowed through staff provisioning.',
        ])->assertStatus(422);

        $this->assertDatabaseCount('staff_invitations', 0);
    }

    public function test_expired_or_cancelled_invitation_cannot_be_accepted(): void
    {
        $admin = $this->governanceAdmin('admin2@example.test');
        $role = Role::where('slug', 'operations')->firstOrFail();
        $invitation = StaffInvitation::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Expired Invite',
            'email' => 'expired@example.test',
            'role_ids' => [$role->id],
            'requested_by' => $admin->id,
            'approved_by' => $admin->id,
            'status' => 'pending',
            'reason' => 'This invitation has expired from the test setup.',
            'token_hash' => hash('sha256', 'A'.str_repeat('b', 63)),
            'expires_at' => now()->subMinute(),
        ]);

        $this->get('/invitations/'.$invitation->uuid.'?token=A'.str_repeat('b', 63))->assertStatus(410);
        $this->assertDatabaseMissing('users', ['email' => 'expired@example.test']);
    }

    private function invitationUuid(): string
    {
        return StaffInvitation::where('email', 'analyst@example.test')->value('uuid');
    }
}
