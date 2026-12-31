<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvestorOrganisationControlPartyReview extends Model
{
    protected $fillable = ['uuid','control_party_id','decision','note','reviewed_by','reviewed_at'];

    protected function casts(): array { return ['reviewed_at' => 'datetime']; }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Ownership review history is immutable.'));
        static::deleting(fn () => throw new LogicException('Ownership review history is retained for audit.'));
    }

    public function controlParty(): BelongsTo { return $this->belongsTo(InvestorOrganisationControlParty::class, 'control_party_id'); }
}
