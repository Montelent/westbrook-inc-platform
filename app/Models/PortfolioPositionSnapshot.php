<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class PortfolioPositionSnapshot extends Model
{
    protected $fillable = [
        'uuid', 'portfolio_id', 'instrument_id', 'as_of_date', 'quantity',
        'book_cost_amount', 'book_cost_currency_code', 'source_type', 'source_reference',
        'payload_hash', 'quality_status', 'recorded_by', 'received_at',
    ];

    protected function casts(): array
    {
        return ['as_of_date' => 'date', 'quantity' => 'decimal:10', 'book_cost_amount' => 'decimal:8', 'received_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Portfolio position snapshots are immutable; record a new snapshot instead.'));
        static::deleting(fn () => throw new LogicException('Portfolio position snapshots are retained for audit and cannot be deleted.'));
    }

    public function portfolio(): BelongsTo
    {
        return $this->belongsTo(InvestmentPortfolio::class, 'portfolio_id');
    }

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(MarketInstrument::class, 'instrument_id');
    }

    public function review(): HasOne
    {
        return $this->hasOne(PortfolioPositionReview::class, 'position_snapshot_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
