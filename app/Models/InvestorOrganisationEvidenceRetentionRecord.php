<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class InvestorOrganisationEvidenceRetentionRecord extends Model
{
    protected $fillable = ['uuid','organisation_account_id','organisation_evidence_id','retention_policy_id','retention_until','legal_hold','lifecycle_status','created_by','requested_by'];

    protected function casts(): array
    {
        return ['retention_until' => 'date', 'legal_hold' => 'boolean', 'disposed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $record): void {
            $dirty = array_keys($record->getDirty());
            if (count(array_diff($dirty, ['lifecycle_status','legal_hold','requested_by','disposed_at','updated_at'])) > 0 || ($record->isDirty('disposed_at') && $record->lifecycle_status !== 'disposed')) {
                throw new LogicException('Retention terms are fixed; create a new governed record to change them.');
            }
        });
        static::deleting(fn () => throw new LogicException('Retention records are retained for audit.'));
    }

    public function organisation(): BelongsTo { return $this->belongsTo(InvestorOrganisationAccount::class, 'organisation_account_id'); }
    public function evidence(): BelongsTo { return $this->belongsTo(InvestorOrganisationEvidence::class, 'organisation_evidence_id'); }
    public function policy(): BelongsTo { return $this->belongsTo(InvestorOrganisationEvidenceRetentionPolicy::class, 'retention_policy_id'); }
    public function events(): HasMany { return $this->hasMany(InvestorOrganisationEvidenceRetentionEvent::class, 'retention_record_id'); }
}