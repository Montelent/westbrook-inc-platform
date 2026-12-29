<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;

class MarketInstrument extends Model
{
    protected $fillable = ['uuid', 'symbol', 'name', 'asset_class', 'venue', 'quote_currency_code', 'provider_symbol', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function quoteCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'quote_currency_code', 'code');
    }

    public function observations(): HasMany
    {
        return $this->hasMany(MarketDataObservation::class, 'instrument_id');
    }
}
