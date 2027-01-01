<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class InvestorOrganisationEvidenceDocument extends Model
{
    protected $hidden = ['storage_disk', 'storage_path'];

    protected $fillable = [
        'uuid','organisation_account_id','organisation_evidence_id','version','storage_disk','storage_path',
        'original_filename','detected_mime','extension','size_bytes','content_sha256','scan_status','scan_method','scan_reference',
        'document_status','malware_scan_status','scanner_provider','scanner_reference','malware_scanned_at','malware_scan_message','storage_deleted_at','uploaded_by','reviewed_by','reviewed_at','review_note',
    ];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'version' => 'integer', 'reviewed_at' => 'datetime', 'malware_scanned_at' => 'datetime', 'storage_deleted_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $document): void {
            $dirty = array_keys($document->getDirty());
            $allowed = ['scan_status','document_status','scan_method','scan_reference','malware_scan_status','scanner_provider','scanner_reference','malware_scanned_at','malware_scan_message','storage_deleted_at','reviewed_by','reviewed_at','review_note','updated_at'];
            if (count(array_diff($dirty, $allowed)) > 0) {
                throw new LogicException('Stored document identity and content metadata are immutable.');
            }
            $disposalUpdate = $document->isDirty('storage_deleted_at')
                && $document->storage_deleted_at !== null
                && $document->document_status === 'disposed'
                && $document->scan_status === $document->getOriginal('scan_status')
                && $document->malware_scan_status === $document->getOriginal('malware_scan_status');
            if ($disposalUpdate) {
                return;
            }
            $scannerUpdate = $document->isDirty('malware_scan_status')
                && $document->scan_status === $document->getOriginal('scan_status')
                && in_array($document->malware_scan_status, ['pending','clean','infected','error','unavailable'], true);
            if ($scannerUpdate) {
                if ($document->document_status === 'available') {
                    throw new LogicException('Scanner results cannot modify an already released document.');
                }
                return;
            }
            $review = in_array($document->getOriginal('scan_status'), ['pending','review_required'], true)
                && in_array($document->scan_status, ['clean','infected','review_required'], true)
                && $document->reviewed_by !== null && $document->reviewed_at !== null
                && strlen(trim((string) $document->review_note)) >= 8
                && ($document->scan_status !== 'clean' || ($document->malware_scan_status === 'clean' && filled($document->scan_method) && filled($document->scan_reference)));
            if (! $review) {
                throw new LogicException('Document release requires a clean automated scan and independent review decision.');
            }
            if ($document->scan_status !== 'clean' && $document->document_status === 'available') {
                throw new LogicException('Only clean documents can be made available.');
            }
        });
        static::deleting(fn () => throw new LogicException('Evidence documents are retained for audit; use governed retention workflows.'));
    }

    public function organisation(): BelongsTo { return $this->belongsTo(InvestorOrganisationAccount::class, 'organisation_account_id'); }
    public function evidence(): BelongsTo { return $this->belongsTo(InvestorOrganisationEvidence::class, 'organisation_evidence_id'); }
    public function uploader(): BelongsTo { return $this->belongsTo(User::class, 'uploaded_by'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function accessLogs(): HasMany { return $this->hasMany(InvestorOrganisationEvidenceDocumentAccessLog::class, 'document_id'); }
}