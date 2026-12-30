<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PortfolioValuationLine extends Model
{
    protected $fillable = [
        'uuid', 'valuation_run_id', 'position_snapshot_id', 'instrument_id', 'market_observation_id',
        'quantity', 'unit_price', 'quote_currency_code', 'market_value_amount', 'status', 'reason',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:10',
            'unit_price' => 'decimal:12',
            'market_value_amount' => 'decimal:22',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Portfolio valuation lines are immutable.'));
        static::deleting(fn () => throw new LogicException('Portfolio valuation lines are retained for audit.'));
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PortfolioValuationRun::class, 'valuation_run_id');
    }

    public function positionSnapshot(): BelongsTo
    {
        return $this->belongsTo(PortfolioPositionSnapshot::class, 'position_snapshot_id');
    }

    public function marketObservation(): BelongsTo
    {
        return $this->belongsTo(MarketDataObservation::class, 'market_observation_id');
    }

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(MarketInstrument::class, 'instrument_id');
    }
}
