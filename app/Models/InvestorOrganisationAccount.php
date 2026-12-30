<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class InvestorOrganisationAccount extends Model
{
    protected $fillable = ['uuid','primary_investor_profile_id','organisation_code','legal_name','country_code','status','created_by','reviewed_by','reviewed_at','review_note','suspended_by','suspended_at','suspension_reason'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'suspended_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $account): void {
            $dirty = array_keys($account->getDirty());
            $review = $account->getOriginal('status') === 'in_review' && in_array($account->status, ['approved','rejected'], true)
                && $account->reviewed_by !== null && $account->reviewed_at !== null && strlen(trim((string) $account->review_note)) >= 8
                && count(array_diff($dirty, ['status','reviewed_by','reviewed_at','review_note','updated_at'])) === 0;
            $suspend = $account->getOriginal('status') === 'approved' && $account->status === 'suspended'
                && $account->suspended_by !== null && $account->suspended_at !== null && strlen(trim((string) $account->suspension_reason)) >= 8
                && count(array_diff($dirty, ['status','suspended_by','suspended_at','suspension_reason','updated_at'])) === 0;
            if (! $review && ! $suspend) throw new LogicException('Organisation accounts require controlled workflow transitions.');
        });
        static::deleting(fn () => throw new LogicException('Organisation accounts are retained for audit.'));
    }

    public function primaryProfile(): BelongsTo { return $this->belongsTo(InvestorProfile::class, 'primary_investor_profile_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function memberships(): HasMany { return $this->hasMany(InvestorOrganisationMembership::class, 'organisation_account_id'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
}
