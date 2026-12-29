<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;\nuse Illuminate\\Database\\Eloquent\\Relations\\HasOne;
use LogicException;

class MarketDataObservation extends Model
{
    protected $fillable = [
        'uuid', 'instrument_id', 'provider_code', 'provider_reference', 'quote_currency_code',
        'last_price', 'bid_price', 'ask_price', 'volume', 'observed_at', 'received_at',
        'quality_status', 'payload_hash', 'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'last_price' => 'decimal:12', 'bid_price' => 'decimal:12', 'ask_price' => 'decimal:12',
            'volume' => 'decimal:8', 'observed_at' => 'datetime', 'received_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Market observations are immutable; record a new observation instead.'));
        static::deleting(fn () => throw new LogicException('Market observations are retained for audit and cannot be deleted.'));
    }

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(MarketInstrument::class, 'instrument_id');
    }

    public function review(): HasOne\n    {\n        return $this->hasOne(MarketObservationReview::class, 'observation_id');\n    }\n\n    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
