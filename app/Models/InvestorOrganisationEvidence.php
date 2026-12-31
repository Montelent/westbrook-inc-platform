<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class InvestorOrganisationEvidence extends Model
{
    protected $fillable = [
        'uuid', 'organisation_account_id', 'evidence_type', 'description',
        'storage_reference', 'content_sha256', 'source_reference', 'issued_on',
        'expires_on', 'status', 'submitted_by', 'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'expires_on' => 'date', 'reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $evidence): void {
            $dirty = array_keys($evidence->getDirty());
            $review = $evidence->getOriginal('status') === 'in_review'
                && in_array($evidence->status, ['accepted', 'quarantined', 'rejected'], true)
                && $evidence->reviewed_by !== null && $evidence->reviewed_at !== null
                && strlen(trim((string) $evidence->review_note)) >= 8
                && count(array_diff($dirty, ['status', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_at'])) === 0;
            if (! $review) {
                throw new LogicException('Organisation evidence requires an independent review transition.');
            }
        });
        static::deleting(fn () => throw new LogicException('Organisation evidence is retained for audit.'));
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(InvestorOrganisationAccount::class, 'organisation_account_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function retentionRecord(): HasOne
    {
        return $this->hasOne(InvestorOrganisationEvidenceRetentionRecord::class, 'organisation_evidence_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(InvestorOrganisationEvidenceDocument::class, 'organisation_evidence_id')->orderByDesc('version');
    }
}
