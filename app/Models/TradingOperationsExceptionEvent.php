<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class TradingOperationsExceptionEvent extends Model
{
    protected $fillable = [
        'uuid', 'exception_id', 'event_type', 'note', 'metadata', 'actor_id', 'occurred_at',
    ];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'occurred_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Trading operations exception events are immutable.'));
        static::deleting(fn () => throw new LogicException('Trading operations exception events are retained for audit.'));
    }

    public function exception(): BelongsTo
    {
        return $this->belongsTo(TradingOperationsException::class, 'exception_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
