<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvestorOrganisationObligationReview extends Model
{
    protected $fillable = ['uuid','obligation_id','decision','note','reviewed_by','reviewed_at'];
    protected function casts(): array { return ['reviewed_at' => 'datetime']; }
    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Obligation review history is immutable.'));
        static::deleting(fn () => throw new LogicException('Obligation review history is retained.'));
    }
    public function obligation(): BelongsTo { return $this->belongsTo(InvestorOrganisationObligation::class, 'obligation_id'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
}
