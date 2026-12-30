<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class TradeExecutionFillReport extends Model
{
    protected $fillable = [
        'uuid', 'trade_order_instruction_id', 'venue', 'external_execution_reference',
        'executed_quantity', 'execution_price', 'quote_currency_code', 'fee_amount',
        'fee_currency_code', 'executed_at', 'settlement_date', 'source_type',
        'source_reference', 'payload_hash', 'reported_by',
    ];

    protected function casts(): array
    {
        return [
            'executed_quantity' => 'decimal:10',
            'execution_price' => 'decimal:12',
            'fee_amount' => 'decimal:10',
            'executed_at' => 'datetime',
            'settlement_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Execution fill reports are immutable.'));
        static::deleting(fn () => throw new LogicException('Execution fill reports are retained for audit.'));
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(TradeOrderInstruction::class, 'trade_order_instruction_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function review(): HasOne
    {
        return $this->hasOne(TradeExecutionFillReview::class, 'execution_fill_report_id');
    }

    public function settlement(): HasOne
    {
        return $this->hasOne(TradeExecutionSettlementReport::class, 'execution_fill_report_id');
    }

    public function statementMatches(): HasMany
    {
        return $this->hasMany(TradeExecutionStatementMatch::class, 'execution_fill_report_id')->latest();
    }

    public function settlement(): HasOne
    {
        return $this->hasOne(TradeExecutionSettlementReport::class, 'execution_fill_report_id');
    }
}
