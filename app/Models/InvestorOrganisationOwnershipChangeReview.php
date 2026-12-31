<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvestorOrganisationOwnershipChangeReview extends Model
{
    protected $fillable = ['uuid','ownership_change_id','decision','note','reviewed_by','reviewed_at'];
    protected function casts(): array { return ['reviewed_at' => 'datetime']; }
    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Ownership change review history is immutable.'));
        static::deleting(fn () => throw new LogicException('Ownership change review history is retained.'));
    }
    public function change(): BelongsTo { return $this->belongsTo(InvestorOrganisationOwnershipChange::class, 'ownership_change_id'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
}
