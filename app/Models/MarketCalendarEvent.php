<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class MarketCalendarEvent extends Model
{
    protected $fillable = [
        'uuid', 'event_type', 'title', 'description', 'country_code', 'currency_code',
        'scheduled_at', 'is_all_day', 'impact', 'source_type', 'source_reference',
        'payload_hash', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'is_all_day' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $event): void {
            if (array_diff(array_keys($event->getDirty()), ['status', 'updated_at']) !== []) {
                throw new LogicException('Market calendar event source data is immutable.');
            }
        });
        static::deleting(fn () => throw new LogicException('Market calendar events cannot be deleted.'));
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function review(): HasOne
    {
        return $this->hasOne(MarketCalendarEventReview::class, 'market_calendar_event_id');
    }
}
