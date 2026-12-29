<?php

namespace App\Services;

use App\Models\ComplianceCase;
use App\Models\ComplianceCaseNote;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ComplianceCaseService
{
    public function create(array $input, User $actor, Request $request): ComplianceCase
    {
        $this->authorize($actor, 'compliance.cases.create');
        abort_unless($actor->status === 'active', 403, 'Only active staff may create compliance cases.');
        $data = validator($input, [
            'category' => ['required', 'in:kyc_review,aml_review,sanctions_screening,complaint,transaction_review,operational,regulatory,other'],
            'subject_type' => ['required', 'in:investor,trader,staff,transaction,portfolio,platform,other'],
            'subject_reference' => ['required', 'string', 'min:2', 'max:120'],
            'title' => ['required', 'string', 'min:5', 'max:180'],
            'summary' => ['required', 'string', 'min:12', 'max:2000'],
            'severity' => ['required', 'in:low,medium,high,critical'],
        ])->validate();

        return DB::transaction(function () use ($data, $actor, $request): ComplianceCase {
            $case = ComplianceCase::create([
                ...$data,
                'uuid' => (string) Str::uuid(),
                'case_code' => 'CMP-'.Str::upper((string) Str::ulid()),
                'status' => 'open',
                'created_by' => $actor->id,
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'compliance.case.created', 'Compliance case created.', null, [
                'case_uuid' => $case->uuid,
                'case_code' => $case->case_code,
                'category' => $case->category,
                'severity' => $case->severity,
                'subject_type' => $case->subject_type,
            ]);

            return $case;
        });
    }

    public function assign(string $uuid, int $assigneeId, string $note, User $actor, Request $request): ComplianceCase
    {
        $this->authorize($actor, 'compliance.cases.assign');
        abort_unless(strlen(trim($note)) >= 8, 422, 'An assignment reason of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $assigneeId, $note, $actor, $request): ComplianceCase {
            $case = ComplianceCase::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($case->status !== 'closed', 409, 'Closed compliance cases cannot be reassigned.');
            $assignee = User::query()->lockForUpdate()->findOrFail($assigneeId);
            abort_unless($assignee->status === 'active'
                && ($assignee->hasPermissionTo('compliance.cases.manage') || $assignee->hasRole('super-admin')), 422, 'Cases can only be assigned to active compliance case managers.');
            $case->forceFill([
                'assigned_to' => $assignee->id,
                'assigned_by' => $actor->id,
                'assigned_at' => now(),
                'assignment_note' => $note,
            ])->save();
            $this->addNoteRecord($case, $actor, 'Case assigned to '.$assignee->name.'. Reason: '.$note);
            app(GovernanceAudit::class)->record($request, $actor->id, $assignee->id, 'compliance.case.assigned', 'Compliance case assigned to an authorised case manager.', null, [
                'case_uuid' => $case->uuid,
                'assignee_id' => $assignee->id,
                'assignment_note' => $note,
            ]);
            app(PlatformNotificationService::class)->send(
                $assignee, 'compliance.case.assigned', 'Compliance case assigned',
                $case->case_code.' has been assigned to you for internal review.', '/compliance', 'compliance_case', $case->uuid,
            );

            return $case;
        });
    }

    public function addNote(string $uuid, string $body, User $actor, Request $request): ComplianceCaseNote
    {
        $this->authorize($actor, 'compliance.cases.note');
        abort_unless(strlen(trim($body)) >= 8 && mb_strlen($body) <= 2000, 422, 'An internal note between 8 and 2,000 characters is required.');

        return DB::transaction(function () use ($uuid, $body, $actor, $request): ComplianceCaseNote {
            $case = ComplianceCase::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($case->status !== 'closed', 409, 'Closed compliance cases cannot receive new notes.');
            $note = $this->addNoteRecord($case, $actor, $body);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'compliance.case.note_added', 'Internal compliance case note added.', null, [
                'case_uuid' => $case->uuid,
                'note_uuid' => $note->uuid,
            ]);

            return $note;
        });
    }

    public function progress(string $uuid, string $nextStatus, string $note, User $actor, Request $request): ComplianceCase
    {
        $this->authorize($actor, 'compliance.cases.manage');
        abort_unless(in_array($nextStatus, ['in_review', 'awaiting_information', 'resolved'], true), 422);
        abort_unless(strlen(trim($note)) >= 8, 422, 'A case progression note of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $nextStatus, $note, $actor, $request): ComplianceCase {
            $case = ComplianceCase::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($case->assigned_to === $actor->id, 403, 'Only the assigned case manager may progress this case.');
            $allowed = [
                'open' => ['in_review'],
                'in_review' => ['awaiting_information', 'resolved'],
                'awaiting_information' => ['in_review', 'resolved'],
            ];
            abort_unless(in_array($nextStatus, $allowed[$case->status] ?? [], true), 409, 'The requested compliance case status transition is not allowed.');
            $this->addNoteRecord($case, $actor, 'Status changed to '.$nextStatus.'. '.$note);
            $case->forceFill([
                'status' => $nextStatus,
                'status_changed_by' => $actor->id,
                'status_changed_at' => now(),
                'status_change_note' => $note,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'compliance.case.'.$nextStatus, 'Compliance case status progressed.', null, [
                'case_uuid' => $case->uuid,
                'status' => $nextStatus,
                'status_note' => $note,
            ]);
            if ($case->created_by !== $actor->id) {
                $creator = User::query()->find($case->created_by);
                if ($creator) {
                    app(PlatformNotificationService::class)->send(
                        $creator, 'compliance.case.status_changed', 'Compliance case updated',
                        $case->case_code.' moved to '.str_replace('_', ' ', $nextStatus).'.', '/compliance', 'compliance_case', $case->uuid,
                    );
                }
            }

            return $case;
        });
    }

    public function close(string $uuid, string $note, User $actor, Request $request): ComplianceCase
    {
        $this->authorize($actor, 'compliance.cases.close');
        abort_unless(strlen(trim($note)) >= 8, 422, 'An independent closure note of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $note, $actor, $request): ComplianceCase {
            $case = ComplianceCase::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($case->status === 'resolved', 409, 'Only resolved compliance cases can be closed.');
            abort_unless($case->created_by !== $actor->id && $case->assigned_to !== $actor->id, 403, 'The case creator and assignee cannot independently close the case.');
            $this->addNoteRecord($case, $actor, 'Independent closure review: '.$note);
            $case->forceFill([
                'status' => 'closed',
                'closed_by' => $actor->id,
                'closed_at' => now(),
                'closure_note' => $note,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'compliance.case.closed', 'Compliance case independently closed.', null, [
                'case_uuid' => $case->uuid,
                'closure_note' => $note,
            ]);
            $recipients = User::query()->whereIn('id', array_filter([$case->created_by, $case->assigned_to]))->get();
            app(PlatformNotificationService::class)->sendToMany(
                $recipients, 'compliance.case.closed', 'Compliance case closed',
                $case->case_code.' has passed independent closure review.', '/compliance', 'compliance_case', $case->uuid,
            );

            return $case;
        });
    }

    private function addNoteRecord(ComplianceCase $case, User $actor, string $body): ComplianceCaseNote
    {
        return ComplianceCaseNote::create([
            'uuid' => (string) Str::uuid(),
            'compliance_case_id' => $case->id,
            'author_id' => $actor->id,
            'note_type' => 'internal',
            'body' => $body,
            'created_at' => now(),
        ]);
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->hasPermissionTo($permission) || $actor->hasRole('super-admin'), 403);
    }
}
