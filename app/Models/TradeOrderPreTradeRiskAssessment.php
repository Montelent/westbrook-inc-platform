<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class TradeOrderPreTradeRiskAssessment extends Model
{
    protected $fillable = [
        'uuid', 'trade_order_instruction_id', 'decision', 'reason_code', 'summary',
        'valuation_run_id', 'reference_price', 'quote_currency_code', 'order_notional_amount',
        'converted_order_notional_amount', 'base_currency_code', 'projected_total_market_value',
        'projected_max_single_instrument_weight', 'projected_instrument_hhi', 'risk_limit_results',
        'source_evidence', 'assessed_by', 'assessed_at',
    ];

    protected function casts(): array
    {
        return [
            'reference_price' => 'decimal:12',
            'order_notional_amount' => 'decimal:10',
            'converted_order_notional_amount' => 'decimal:10',
            'projected_total_market_value' => 'decimal:10',
            'projected_max_single_instrument_weight' => 'decimal:8',
            'projected_instrument_hhi' => 'decimal:8',
            'risk_limit_results' => 'array',
            'source_evidence' => 'array',
            'assessed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Pre-trade risk assessments are immutable.'));
        static::deleting(fn () => throw new LogicException('Pre-trade risk assessments are retained for audit.'));
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(TradeOrderInstruction::class, 'trade_order_instruction_id');
    }

    public function valuationRun(): BelongsTo
    {
        return $this->belongsTo(PortfolioValuationRun::class, 'valuation_run_id');
    }

    public function assessor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessed_by');
    }
}
