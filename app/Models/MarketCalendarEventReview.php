<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class MarketCalendarEventReview extends Model
{
    protected $fillable = [
        'uuid', 'market_calendar_event_id', 'decision', 'note', 'reviewed_by', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Market calendar reviews are immutable.'));
        static::deleting(fn () => throw new LogicException('Market calendar reviews are retained for audit.'));
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(MarketCalendarEvent::class, 'market_calendar_event_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
