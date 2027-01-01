<?php

namespace App\\Services;

use App\\Models\\InvestorOrganisationEvidenceDocument;
use App\\Models\\InvestorOrganisationEvidenceDocumentAccessLog;
use App\\Models\\InvestorOrganisationEvidenceRetentionEvent;
use App\\Models\\InvestorOrganisationEvidenceRetentionRecord;
use App\\Models\\User;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Storage;
use Illuminate\\Support\\Str;
use RuntimeException;

class InvestorOrganisationEvidenceDisposalService
{
    public function execute(string $uuid, string $note, User $actor, Request $request): void
    {
        abort_unless($actor->status === 'active' && $actor->can('investor.organisations.evidence.disposal.execute'), 403);

        $record = InvestorOrganisationEvidenceRetentionRecord::with(['organisation','evidence.documents'])
            ->where('uuid', $uuid)->firstOrFail();

        abort_unless($record->lifecycle_status === 'disposal_authorised', 409, 'Only independently authorised disposal can be executed.');
        abort_unless(! $record->legal_hold && $record->retention_until->lte(today()), 409, 'A legal hold or unexpired retention period prevents disposal.');
        abort_unless(! $record->organisation->memberships()->where('user_id', $actor->id)->where('status', 'approved')->exists(), 403);

        $documents = $record->evidence->documents;
        foreach ($documents as $document) {
            if ($document->storage_deleted_at !== null) {
                continue;
            }

            $disk = Storage::disk($document->storage_disk);
            if ($disk->exists($document->storage_path) && ! $disk->delete($document->storage_path)) {
                throw new RuntimeException('A private evidence document could not be deleted. Disposal remains incomplete.');
            }
            if ($disk->exists($document->storage_path)) {
                throw new RuntimeException('Storage provider did not confirm document deletion. Disposal remains incomplete.');
            }

            DB::transaction(function () use ($document, $actor, $request, $note): void {
                $locked = InvestorOrganisationEvidenceDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
                if ($locked->storage_deleted_at !== null) {
                    return;
                }
                $locked->forceFill([
                    'storage_deleted_at' => now(),
                    'document_status' => 'disposed',
                ])->save();

                InvestorOrganisationEvidenceDocumentAccessLog::create([
                    'uuid' => (string) Str::uuid(),
                    'document_id' => $locked->id,
                    'actor_id' => $actor->id,
                    'action' => 'governed_disposal',
                    'ip_address' => $request->ip(),
                    'user_agent_hash' => $request->userAgent() ? hash('sha256', $request->userAgent()) : null,
                    'created_at' => now(),
                ]);

                app(GovernanceAudit::class)->record($request, $actor->id, $locked->uploaded_by,
                    'investor.organisation.evidence.document.disposed',
                    'Private evidence document deleted under an independently authorised retention disposal.',
                    null, ['document_uuid' => $locked->uuid, 'sha256' => $locked->content_sha256, 'note' => trim($note)]);
            });
        }

        DB::transaction(function () use ($uuid, $actor, $request, $note): void {
            $record = InvestorOrganisationEvidenceRetentionRecord::with('organisation')->where('uuid', $uuid)->lockForUpdate()->firstOrFail();
            abort_unless($record->lifecycle_status === 'disposal_authorised' && ! $record->legal_hold && $record->retention_until->lte(today()), 409);
            $remaining = InvestorOrganisationEvidenceDocument::where('organisation_evidence_id', $record->organisation_evidence_id)
                ->whereNull('storage_deleted_at')->exists();
            abort_unless(! $remaining, 409, 'Disposal cannot be completed while any evidence document remains stored.');

            $record->forceFill(['lifecycle_status' => 'disposed', 'disposed_at' => now()])->save();
            InvestorOrganisationEvidenceRetentionEvent::create([
                'uuid' => (string) Str::uuid(),
                'retention_record_id' => $record->id,
                'event_type' => 'disposal_executed',
                'from_status' => 'disposal_authorised',
                'to_status' => 'disposed',
                'note' => trim($note),
                'actor_id' => $actor->id,
                'metadata' => ['document_count' => $record->evidence->documents()->count()],
                'created_at' => now(),
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null,
                'investor.organisation.evidence.retention.disposal.executed',
                'Authorised evidence disposal completed and recorded.',
                null, ['retention_record_uuid' => $record->uuid, 'note' => trim($note)]);
        });
    }
}
