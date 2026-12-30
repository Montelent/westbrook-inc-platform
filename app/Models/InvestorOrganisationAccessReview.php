<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvestorOrganisationAccessReview extends Model
{
    protected $fillable = ['uuid','organisation_membership_id','cycle_key','decision','note','reviewed_by','reviewed_at'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Organisation access reviews are immutable.'));
        static::deleting(fn () => throw new LogicException('Organisation access reviews are retained for audit.'));
    }

    public function membership(): BelongsTo { return $this->belongsTo(InvestorOrganisationMembership::class, 'organisation_membership_id'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
}
