<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvestorOrganisationEvidenceRetentionEvent extends Model
{
    public $timestamps = false;
    protected $fillable = ['uuid','retention_record_id','event_type','from_status','to_status','note','actor_id','metadata','created_at'];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Retention lifecycle events are immutable.'));
        static::deleting(fn () => throw new LogicException('Retention lifecycle events are retained for audit.'));
    }

    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'actor_id'); }
}