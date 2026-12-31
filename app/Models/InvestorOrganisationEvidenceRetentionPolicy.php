<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvestorOrganisationEvidenceRetentionPolicy extends Model
{
    protected $fillable = ['uuid','organisation_account_id','policy_code','title','description','retention_days','effective_on','status','created_by','reviewed_by','reviewed_at','review_note'];

    protected function casts(): array
    {
        return ['effective_on' => 'date', 'reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $policy): void {
            $dirty = array_keys($policy->getDirty());
            $review = $policy->getOriginal('status') === 'in_review'
                && in_array($policy->status, ['active', 'rejected'], true)
                && $policy->reviewed_by !== null && $policy->reviewed_at !== null
                && strlen(trim((string) $policy->review_note)) >= 8
                && count(array_diff($dirty, ['status','reviewed_by','reviewed_at','review_note','updated_at'])) === 0;
            if (! $review) throw new LogicException('Retention policies require independent review; create a new version to change policy terms.');
        });
        static::deleting(fn () => throw new LogicException('Retention policies are retained for audit.'));
    }

    public function organisation(): BelongsTo { return $this->belongsTo(InvestorOrganisationAccount::class, 'organisation_account_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}