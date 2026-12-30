<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class PortfolioCashBalanceSnapshot extends Model
{
    protected $fillable = [
        'uuid', 'cash_account_id', 'as_of_at', 'ledger_balance', 'available_balance',
        'source_type', 'source_reference', 'payload_hash', 'recorded_by', 'received_at',
    ];

    protected function casts(): array
    {
        return [
            'as_of_at' => 'datetime',
            'ledger_balance' => 'decimal:10',
            'available_balance' => 'decimal:10',
            'received_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Portfolio cash balance snapshots are immutable.'));
        static::deleting(fn () => throw new LogicException('Portfolio cash balance snapshots are retained for audit.'));
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(PortfolioCashAccount::class, 'cash_account_id');
    }

    public function review(): HasOne
    {
        return $this->hasOne(PortfolioCashBalanceReview::class, 'cash_balance_snapshot_id');
    }
}
