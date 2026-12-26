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
use Tests\TestCase;

class StaffInvitationTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPermissions(string $email, array $permissions): User
    {
        $this->seed(RolePermissionSeeder::class);
        $role = Role::firstOrCreate(['slug' => 'test-'.str_replace(['@', '.'], '-', $email)], [
            'name' => 'Test Governance Role',
            'is_system' => true,
        ]);
        $role->permissions()->sync(Permission::whereIn('slug', $permissions)->pluck('id'));

        $user = User::create([
            'name' => 'Governance User',
            'email' => $email,
            'password' => Hash::make('StrongPassword!234'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $user->roles()->attach($role);
        $user->forceFill([
            'two_factor_secret' => Crypt::encryptString('test-secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user;
    }

    public function test_invitation_requires_independent_approval_before_email_is_sent(): void
    {
        Notification::fake();
        $requester = $this->userWithPermissions('inviter@example.test', ['users.invite']);
        $reviewer = $this->userWithPermissions('reviewer@example.test', ['users.invite', 'roles.manage']);
        $finance = Role::where('slug', 'finance')->firstOrFail();

        $this->actingAs($requester)->post('/management/admin/invitations', [
            'name' => 'New Finance Officer',
            'email' => 'NEW.FINANCE@example.test',
            'role_ids' => [$finance->id],
            'reason' => 'Finance team headcount approved for quarter.',
        ])->assertSessionHasNoErrors();

        $invitation = StaffInvitation::firstOrFail();
        $this->assertSame('pending_review', $invitation->status);
        $this->assertSame('new.finance@example.test', $invitation->email);
        Notification::assertNothingSent();

        $this->actingAs($reviewer)->post('/management/admin/invitations/'.$invitation->id.'/review', [
            'decision' => 'approve',
            'review_note' => 'Role and business need independently verified.',
        ])->assertSessionHasNoErrors();

        $this->assertSame('pending_acceptance', $invitation->fresh()->status);
        $this->assertNotNull($invitation->fresh()->token_hash);
        $this->assertTrue($invitation->fresh()->expires_at->isFuture());
        Notification::assertSentOnDemand(StaffInvitationNotification::class);
    }

    public function test_invitation_requester_cannot_approve_their_own_invitation(): void
    {
        $admin = $this->userWithPermissions('dual-admin@example.test', ['users.invite', 'roles.manage']);
        $role = Role::where('slug', 'operations')->firstOrFail();

        $this->actingAs($admin)->post('/management/admin/invitations', [
            'name' => 'Operations Staff',
            'email' => 'ops-new@example.test',
            'role_ids' => [$role->id],
            'reason' => 'Operations coverage requires another staff member.',
        ])->assertSessionHasNoErrors();

        $invitation = StaffInvitation::firstOrFail();

        $this->actingAs($admin)->post('/management/admin/invitations/'.$invitation->id.'/review', [
            'decision' => 'approve',
            'review_note' => 'I am approving my own invitation request.',
        ])->assertForbidden();

        $this->assertSame('pending_review', $invitation->fresh()->status);
    }

    public function test_acceptance_creates_verified_but_inactive_account_and_consumes_token(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $role = Role::where('slug', 'finance')->firstOrFail();
        $token = str_repeat('a', 64);
        $invitation = StaffInvitation::create([
            'requested_by' => User::create([
                'name' => 'Inviter',
                'email' => 'creator@example.test',
                'password' => Hash::make('StrongPassword!234'),
                'status' => 'active',
            ])->id,
            'name' => 'New Finance Officer',
            'email' => 'new.finance@example.test',
            'role_ids' => [$role->id],
            'reason' => 'Finance team headcount approved for quarter.',
            'status' => 'pending_acceptance',
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addHours(48),
            'reviewed_at' => now(),
        ]);

        $this->post('/staff-invitations/'.$invitation->id.'/'.$token, [
            'name' => 'New Finance Officer',
            'password' => 'StrongPassword!234',
            'password_confirmation' => 'StrongPassword!234',
        ])->assertRedirect('/login');

        $user = User::where('email', 'new.finance@example.test')->firstOrFail();
        $this->assertSame('pending', $user->status);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->hasRole('finance'));
        $this->assertSame('accepted', $invitation->fresh()->status);
        $this->assertNull($invitation->fresh()->token_hash);

        $this->post('/staff-invitations/'.$invitation->id.'/'.$token, [
            'name' => 'New Finance Officer',
            'password' => 'StrongPassword!234',
            'password_confirmation' => 'StrongPassword!234',
        ])->assertNotFound();
    }

    public function test_expired_invitation_cannot_be_accepted(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $requester = User::create([
            'name' => 'Inviter',
            'email' => 'expired-creator@example.test',
            'password' => Hash::make('StrongPassword!234'),
            'status' => 'active',
        ]);
        $token = str_repeat('b', 64);
        $invitation = StaffInvitation::create([
            'requested_by' => $requester->id,
            'name' => 'Expired Invitee',
            'email' => 'expired@example.test',
            'role_ids' => [Role::where('slug', 'operations')->value('id')],
            'reason' => 'Operations coverage requires another staff member.',
            'status' => 'pending_acceptance',
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->subMinute(),
        ]);

        $this->get('/staff-invitations/'.$invitation->id.'/'.$token)->assertNotFound();
        $this->assertDatabaseMissing('users', ['email' => 'expired@example.test']);
    }
}
