<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvestorOrganisationObligation extends Model
{
    protected $fillable = ['uuid','organisation_account_id','obligation_type','title','description','jurisdiction','authority_reference','due_date','frequency','responsible_user_id','supporting_evidence_id','status','submitted_by','reviewed_by','reviewed_at','review_note'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $obligation): void {
            $dirty = array_keys($obligation->getDirty());
            $valid = $obligation->getOriginal('status') === 'in_review'
                && in_array($obligation->status, ['accepted','quarantined','rejected'], true)
                && $obligation->reviewed_by !== null && $obligation->reviewed_at !== null
                && strlen(trim((string) $obligation->review_note)) >= 8
                && count(array_diff($dirty, ['status','reviewed_by','reviewed_at','review_note','updated_at'])) === 0;
            if (! $valid) throw new LogicException('Institutional obligations are immutable except for independent review.');
        });
        static::deleting(fn () => throw new LogicException('Institutional obligation records are retained for audit.'));
    }

    public function organisation(): BelongsTo { return $this->belongsTo(InvestorOrganisationAccount::class, 'organisation_account_id'); }
    public function responsible(): BelongsTo { return $this->belongsTo(User::class, 'responsible_user_id'); }
    public function submitter(): BelongsTo { return $this->belongsTo(User::class, 'submitted_by'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function evidence(): BelongsTo { return $this->belongsTo(InvestorOrganisationEvidence::class, 'supporting_evidence_id'); }
}
