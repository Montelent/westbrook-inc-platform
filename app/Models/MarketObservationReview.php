<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use LogicException;

class MarketObservationReview extends Model
{
    protected $fillable = ['uuid', 'observation_id', 'decision', 'note', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Market observation reviews are immutable.'));
        static::deleting(fn () => throw new LogicException('Market observation reviews are retained for audit.'));
    }

    public function observation(): BelongsTo
    {
        return $this->belongsTo(MarketDataObservation::class, 'observation_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
