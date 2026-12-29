<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TraderMandateAssignment;
use App\Models\TraderProfile;
use App\Models\TradingMandate;
use App\Models\User;
use App\Notifications\PlatformActivityNotification;
use App\Services\ComplianceCaseService;
use App\Services\PlatformNotificationService;
use App\Services\TraderActivityService;
use App\Services\TraderPortalService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlatformNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, array $roles = []): User
    {
        $user = User::create([
            'name' => 'Notification Test User',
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
            'complianceMaker' => $this->user('notification-compliance-maker@example.test', ['compliance']),
            'complianceAssignee' => $this->user('notification-compliance-assignee@example.test', ['compliance']),
            'manager' => $this->user('notification-manager@example.test', ['management']),
            'trader' => $this->user('notification-trader@example.test', ['trader']),
            'reviewer' => $this->user('notification-reviewer@example.test', ['management']),
        ];
    }

    private function request(): Request
    {
        return Request::create('/notifications', 'POST', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_USER_AGENT' => 'PHPUnit',
        ]);
    }

    private function approvedTraderProfile(User $trader, User $reviewer): TraderProfile
    {
        $portal = app(TraderPortalService::class);
        $profile = $portal->createProfile([
            'specialization' => 'Fixed income research',
            'experience_summary' => 'Seven years of institutional research experience.',
            'strategy_description' => 'Documented fixed income strategy and approved mandate process.',
        ], $trader, $this->request());
        $portal->submitProfile($profile->uuid, $trader, $this->request());

        return $portal->reviewProfile($profile->uuid, 'approve', 'Independent profile approval.', $reviewer, $this->request());
    }

    private function approvedMandate(User $maker, User $reviewer): TradingMandate
    {
        $portal = app(TraderPortalService::class);
        $mandate = $portal->createMandate([
            'mandate_code' => 'NOTIFY-MANDATE-01',
            'name' => 'Notification test mandate',
            'description' => 'Mandate created to test notification workflow delivery.',
            'strategy_reference' => 'NOTIFY-STRAT-01',
            'permitted_instruments' => ['Government Bonds'],
            'effective_from' => now()->subMonth()->toDateString(),
            'effective_to' => now()->addMonths(2)->toDateString(),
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

    public function test_compliance_case_events_notify_assignee_creator_and_case_stakeholders(): void
    {
        $actors = $this->actors();
        $service = app(ComplianceCaseService::class);
        $case = $service->create([
            'category' => 'operational',
            'subject_type' => 'platform',
            'subject_reference' => 'OPS-NOTIFY-001',
            'title' => 'Review operational exception',
            'summary' => 'An internal operational exception requires documented review.',
            'severity' => 'medium',
        ], $actors['complianceMaker'], $this->request());

        $service->assign($case->uuid, $actors['complianceAssignee']->id, 'Assign to the compliance review officer.', $actors['complianceMaker'], $this->request());
        $this->assertSame('compliance.case.assigned', $actors['complianceAssignee']->notifications()->firstOrFail()->data['event_key']);

        $service->progress($case->uuid, 'in_review', 'Assigned officer has commenced the internal review.', $actors['complianceAssignee'], $this->request());
        $this->assertSame('compliance.case.status_changed', $actors['complianceMaker']->notifications()->firstOrFail()->data['event_key']);

        $service->progress($case->uuid, 'resolved', 'Review is complete and the resolution is documented.', $actors['complianceAssignee'], $this->request());
        $service->close($case->uuid, 'Independent reviewer confirms the case resolution.', $actors['manager'], $this->request());

        $this->assertSame(3, $actors['complianceMaker']->notifications()->count());
        $this->assertSame(2, $actors['complianceAssignee']->notifications()->count());
        $this->assertSame(0, $actors['manager']->notifications()->count());
    }

    public function test_trader_activity_review_notifies_the_activity_owner(): void
    {
        $actors = $this->actors();
        $profile = $this->approvedTraderProfile($actors['trader'], $actors['reviewer']);
        $mandate = $this->approvedMandate($actors['manager'], $actors['reviewer']);
        $assignment = $this->activeAssignment($profile, $mandate, $actors['manager'], $actors['reviewer']);
        $record = app(TraderActivityService::class)->create([
            'assignment_uuid' => $assignment->uuid,
            'trade_date' => now()->toDateString(),
            'executed_at' => now()->format('Y-m-d H:i:s'),
            'instrument_name' => 'Government Bond 2032',
            'instrument_code' => 'GB-2032',
            'side' => 'buy',
            'quantity' => '12.12345678',
            'execution_price' => '99.87654321',
            'currency_code' => 'NGN',
            'broker_reference' => 'NOTIFY-BROKER-01',
            'source_type' => 'broker_statement',
            'source_reference' => 'NOTIFY-STATEMENT-01',
            'source_note' => 'Activity details transcribed from a broker statement for review.',
        ], $actors['trader'], $this->request());
        app(TraderActivityService::class)->submit($record->uuid, $actors['trader'], $this->request());
        app(TraderActivityService::class)->review($record->uuid, 'verify', 'Source reference reviewed independently.', $actors['reviewer'], $this->request());

        $notification = $actors['trader']->notifications()->get()->first(fn ($item) => $item->data['event_key'] === 'trading.activity.verified');
        $this->assertNotNull($notification);
        $this->assertSame('trading.activity.verified', $notification->data['event_key']);
        $this->assertSame('/trading/activity', $notification->data['action_url']);
    }

    public function test_notification_inbox_and_read_actions_are_user_scoped(): void
    {
        $actors = $this->actors();
        $service = app(PlatformNotificationService::class);
        $service->send($actors['trader'], 'test.event', 'Test notification', 'A private test notification.', '/trading', 'test', 'TEST-001');
        $service->send($actors['manager'], 'test.event', 'Other notification', 'A different user's notification.', '/management', 'test', 'TEST-002');
        $notification = $actors['trader']->unreadNotifications()->firstOrFail();

        $this->actingAs($actors['trader'])->get('/notifications')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Notifications/Index')
                ->has('notifications', 1)
                ->where('unreadCount', 1)
                ->where('notificationsUnreadCount', 1)
            );

        $this->actingAs($actors['trader'])->post('/notifications/'.$notification->id.'/read')->assertRedirect();
        $this->assertNotNull($actors['trader']->notifications()->findOrFail($notification->id)->read_at);
        $this->assertNull($actors['manager']->unreadNotifications()->firstOrFail()->read_at);

        $this->actingAs($actors['trader'])->post('/notifications/'.$actors['manager']->notifications()->firstOrFail()->id.'/read')->assertNotFound();
        $this->assertSame(['database'], (new PlatformActivityNotification('test', 'Title', 'Body', '/trading', 'test', 'REF'))->via($actors['trader']));
    }

    public function test_mark_all_read_only_updates_current_users_notifications(): void
    {
        $actors = $this->actors();
        $service = app(PlatformNotificationService::class);
        $service->send($actors['trader'], 'test.one', 'First', 'First notification body.', '/trading', 'test', 'REF-1');
        $service->send($actors['trader'], 'test.two', 'Second', 'Second notification body.', '/trading', 'test', 'REF-2');
        $service->send($actors['manager'], 'test.other', 'Other', 'Another user's notification.', '/management', 'test', 'REF-3');

        $this->actingAs($actors['trader'])->post('/notifications/read-all')->assertRedirect();
        $this->assertSame(0, $actors['trader']->unreadNotifications()->count());
        $this->assertSame(1, $actors['manager']->unreadNotifications()->count());
    }
}
