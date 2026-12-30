<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PortfolioCashBalanceReview extends Model
{
    protected $fillable = [
        'uuid', 'cash_balance_snapshot_id', 'decision', 'note', 'reviewed_by', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Portfolio cash balance reviews are immutable.'));
        static::deleting(fn () => throw new LogicException('Portfolio cash balance reviews are retained for audit.'));
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(PortfolioCashBalanceSnapshot::class, 'cash_balance_snapshot_id');
    }
}
