<?php

namespace Tests\Feature;

use App\Models\ComplianceCase;
use App\Models\ComplianceCaseNote;
use App\Models\Role;
use App\Models\User;
use App\Services\ComplianceCaseService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ComplianceCaseWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, array $roles): User
    {
        $user = User::create([
            'name' => 'Compliance Test User',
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
            'creator' => $this->user('compliance-creator@example.test', ['compliance']),
            'assignee' => $this->user('compliance-assignee@example.test', ['compliance']),
            'reviewer' => $this->user('compliance-reviewer@example.test', ['management']),
            'trader' => $this->user('compliance-trader@example.test', ['trader']),
        ];
    }

    private function request(): Request
    {
        return Request::create('/compliance', 'POST', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_USER_AGENT' => 'PHPUnit',
        ]);
    }

    private function createCase(User $creator): ComplianceCase
    {
        return app(ComplianceCaseService::class)->create([
            'category' => 'transaction_review',
            'subject_type' => 'transaction',
            'subject_reference' => 'TXN-INT-2026-001',
            'title' => 'Review transaction reference anomaly',
            'summary' => 'Review the recorded transaction reference and supporting internal notes.',
            'severity' => 'medium',
        ], $creator, $this->request());
    }

    public function test_compliance_case_requires_assignment_progress_and_independent_closure(): void
    {
        $actors = $this->actors();
        $service = app(ComplianceCaseService::class);
        $case = $this->createCase($actors['creator']);
        $this->assertSame('open', $case->status);

        $assigned = $service->assign($case->uuid, $actors['assignee']->id, 'Assigned for internal compliance review.', $actors['creator'], $this->request());
        $this->assertSame($actors['assignee']->id, $assigned->assigned_to);

        $inReview = $service->progress($case->uuid, 'in_review', 'Review has started and source references are being checked.', $actors['assignee'], $this->request());
        $this->assertSame('in_review', $inReview->status);
        $resolved = $service->progress($case->uuid, 'resolved', 'Review completed and required actions have been documented.', $actors['assignee'], $this->request());
        $this->assertSame('resolved', $resolved->status);

        $closed = $service->close($case->uuid, 'Independent closure review confirms the documented resolution.', $actors['reviewer'], $this->request());
        $this->assertSame('closed', $closed->status);
        $this->assertSame($actors['reviewer']->id, $closed->closed_by);
        $this->assertGreaterThanOrEqual(3, $closed->notes()->count());
    }

    public function test_case_creator_or_assignee_cannot_close_their_own_case(): void
    {
        $actors = $this->actors();
        $service = app(ComplianceCaseService::class);
        $case = $this->createCase($actors['creator']);
        $service->assign($case->uuid, $actors['assignee']->id, 'Assigned to another compliance officer.', $actors['creator'], $this->request());
        $service->progress($case->uuid, 'in_review', 'Assigned officer started compliance review.', $actors['assignee'], $this->request());
        $service->progress($case->uuid, 'resolved', 'Assigned officer documented the case resolution.', $actors['assignee'], $this->request());

        $actors['creator']->roles()->attach(Role::where('slug', 'management')->firstOrFail());
        $actors['assignee']->roles()->attach(Role::where('slug', 'management')->firstOrFail());
        try {
            $service->close($case->uuid, 'Creator must not independently close own case.', $actors['creator'], $this->request());
            $this->fail('The case creator must not close their own case.');
        } catch (HttpException) {
            $this->assertSame('resolved', $case->fresh()->status);
        }

        try {
            $service->close($case->uuid, 'Assignee must not independently close assigned case.', $actors['assignee'], $this->request());
            $this->fail('The assigned case manager must not close the case.');
        } catch (HttpException) {
            $this->assertSame('resolved', $case->fresh()->status);
        }
    }

    public function test_case_notes_are_append_only_and_closed_cases_reject_new_notes(): void
    {
        $actors = $this->actors();
        $service = app(ComplianceCaseService::class);
        $case = $this->createCase($actors['creator']);
        $note = $service->addNote($case->uuid, 'Internal note records source reference review progress.', $actors['creator'], $this->request());
        $this->assertDatabaseHas('compliance_case_notes', ['id' => $note->id, 'note_type' => 'internal']);

        $actors['reviewer']->forceFill(['status' => 'active'])->save();
        $service->assign($case->uuid, $actors['assignee']->id, 'Assign case to compliance case manager.', $actors['creator'], $this->request());
        $service->progress($case->uuid, 'in_review', 'Assigned officer commenced case review.', $actors['assignee'], $this->request());
        $service->progress($case->uuid, 'resolved', 'Assigned officer documented resolution.', $actors['assignee'], $this->request());
        $service->close($case->uuid, 'Independent reviewer approved the documented resolution.', $actors['reviewer'], $this->request());

        $this->expectException(HttpException::class);
        $service->addNote($case->uuid, 'This note must not be added after closure.', $actors['creator'], $this->request());
    }

    public function test_trader_role_has_no_compliance_case_access(): void
    {
        $actors = $this->actors();
        $this->assertFalse($actors['trader']->hasPermissionTo('compliance.access'));
        $this->assertFalse($actors['trader']->hasPermissionTo('compliance.cases.read'));
        $this->assertFalse($actors['trader']->hasPermissionTo('compliance.cases.create'));
    }

    public function test_compliance_register_is_available_only_to_authorised_compliance_and_management_users(): void
    {
        $actors = $this->actors();
        $case = $this->createCase($actors['creator']);
        $actors['creator']->forceFill([
            'two_factor_secret' => Crypt::encryptString('test-secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->actingAs($actors['creator'])->get('/compliance')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Portals/Compliance')
                ->has('cases', 1)
                ->where('cases.0.uuid', $case->uuid)
                ->where('currentUserId', $actors['creator']->id)
                ->has('assignees', 2)
            );

        $actors['trader']->forceFill([
            'two_factor_secret' => Crypt::encryptString('test-secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();
        $this->actingAs($actors['trader'])->get('/compliance')->assertForbidden();
    }

    public function test_postgres_rejects_case_and_note_mutation(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL-only compliance case guards.');
        }

        $actors = $this->actors();
        $case = $this->createCase($actors['creator']);
        $note = app(ComplianceCaseService::class)->addNote($case->uuid, 'Internal note retained for audit purposes.', $actors['creator'], $this->request());

        try {
            DB::transaction(fn () => DB::table('compliance_cases')->where('id', $case->id)->update(['title' => 'Direct SQL tampering']));
            $this->fail('PostgreSQL must reject direct compliance case mutation.');
        } catch (QueryException) {
            $this->assertDatabaseHas('compliance_cases', ['id' => $case->id, 'title' => 'Review transaction reference anomaly']);
        }

        try {
            DB::transaction(fn () => DB::table('compliance_case_notes')->where('id', $note->id)->update(['body' => 'Tampered note']));
            $this->fail('PostgreSQL must reject direct compliance note mutation.');
        } catch (QueryException) {
            $this->assertDatabaseHas('compliance_case_notes', ['id' => $note->id, 'body' => 'Internal note retained for audit purposes.']);
        }
    }
}
