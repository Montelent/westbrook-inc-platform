<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class TradeExecutionStatementMatch extends Model
{
    protected $fillable = [
        'uuid', 'execution_fill_report_id', 'settlement_report_id', 'source_institution',
        'masked_account_reference', 'statement_reference', 'statement_line_reference',
        'venue', 'external_execution_reference', 'side', 'instrument_symbol', 'executed_at',
        'executed_quantity', 'execution_price', 'currency_code', 'gross_amount', 'fee_amount',
        'net_cash_amount', 'settlement_status', 'settlement_date', 'match_status',
        'mismatch_reasons', 'payload_hash', 'reported_by',
    ];

    protected function casts(): array
    {
        return [
            'executed_at' => 'datetime',
            'executed_quantity' => 'decimal:10',
            'execution_price' => 'decimal:12',
            'gross_amount' => 'decimal:12',
            'fee_amount' => 'decimal:12',
            'net_cash_amount' => 'decimal:12',
            'settlement_date' => 'date',
            'mismatch_reasons' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Statement reconciliation records are immutable.'));
        static::deleting(fn () => throw new LogicException('Statement reconciliation records are retained for audit.'));
    }

    public function fill(): BelongsTo
    {
        return $this->belongsTo(TradeExecutionFillReport::class, 'execution_fill_report_id');
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(TradeExecutionSettlementReport::class, 'settlement_report_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function review(): HasOne
    {
        return $this->hasOne(TradeExecutionStatementMatchReview::class, 'statement_match_id');
    }

    public function postSettlementReconciliations(): HasMany
    {
        return $this->hasMany(TradePostSettlementReconciliation::class, 'statement_match_id')->latest();
    }
}
