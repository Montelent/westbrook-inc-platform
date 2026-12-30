<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class InvestorOrganisationMembership extends Model
{
    protected $fillable = ['uuid','organisation_account_id','user_id','access_role','status','requested_by','reviewed_by','reviewed_at','review_note','revoked_by','revoked_at','revocation_reason'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $membership): void {
            $dirty = array_keys($membership->getDirty());
            $review = $membership->getOriginal('status') === 'in_review' && in_array($membership->status, ['approved','rejected'], true)
                && $membership->reviewed_by !== null && $membership->reviewed_at !== null && strlen(trim((string) $membership->review_note)) >= 8
                && count(array_diff($dirty, ['status','reviewed_by','reviewed_at','review_note','updated_at'])) === 0;
            $revoke = $membership->getOriginal('status') === 'approved' && $membership->status === 'revoked'
                && $membership->revoked_by !== null && $membership->revoked_at !== null && strlen(trim((string) $membership->revocation_reason)) >= 8
                && count(array_diff($dirty, ['status','revoked_by','revoked_at','revocation_reason','updated_at'])) === 0;
            if (! $review && ! $revoke) throw new LogicException('Organisation memberships require controlled workflow transitions.');
        });
        static::deleting(fn () => throw new LogicException('Organisation memberships are retained for audit.'));
    }

    public function organisation(): BelongsTo { return $this->belongsTo(InvestorOrganisationAccount::class, 'organisation_account_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function accessReviews(): HasMany { return $this->hasMany(InvestorOrganisationAccessReview::class, 'organisation_membership_id'); }
    public function requestedBy(): BelongsTo { return $this->belongsTo(User::class, 'requested_by'); }
}
