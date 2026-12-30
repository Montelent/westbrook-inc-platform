<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class TradingOperationsException extends Model
{
    protected $fillable = [
        'uuid', 'category', 'severity', 'status', 'source_type', 'source_uuid',
        'trade_order_instruction_id', 'portfolio_id', 'title', 'description', 'details',
        'opened_by', 'assigned_to', 'resolved_by', 'resolved_at', 'resolution_note',
    ];

    protected function casts(): array
    {
        return ['details' => 'array', 'resolved_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Trading operations exceptions cannot be deleted.'));
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(TradeOrderInstruction::class, 'trade_order_instruction_id');
    }

    public function portfolio(): BelongsTo
    {
        return $this->belongsTo(InvestmentPortfolio::class, 'portfolio_id');
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TradingOperationsExceptionEvent::class, 'exception_id')->latest('occurred_at');
    }
}
