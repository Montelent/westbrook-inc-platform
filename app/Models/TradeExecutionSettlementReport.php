<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class TradeExecutionSettlementReport extends Model
{
    protected $fillable = [
        'uuid', 'execution_fill_report_id', 'settlement_reference', 'status',
        'settlement_date', 'cash_movement_direction', 'gross_amount', 'fee_amount',
        'net_cash_amount', 'currency_code', 'source_type', 'source_reference',
        'payload_hash', 'reported_by',
    ];

    protected function casts(): array
    {
        return [
            'settlement_date' => 'date',
            'gross_amount' => 'decimal:12',
            'fee_amount' => 'decimal:12',
            'net_cash_amount' => 'decimal:12',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Settlement reports are immutable.'));
        static::deleting(fn () => throw new LogicException('Settlement reports are retained for audit.'));
    }

    public function fill(): BelongsTo
    {
        return $this->belongsTo(TradeExecutionFillReport::class, 'execution_fill_report_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function review(): HasOne
    {
        return $this->hasOne(TradeExecutionSettlementReview::class, 'settlement_report_id');
    }
}
