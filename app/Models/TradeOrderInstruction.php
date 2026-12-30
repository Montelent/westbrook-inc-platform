<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class TradeOrderInstruction extends Model
{
    protected $fillable = [
        'uuid', 'order_reference', 'trader_profile_id', 'trader_mandate_assignment_id',
        'trading_mandate_id', 'portfolio_id', 'instrument_id', 'side', 'order_type',
        'quantity', 'limit_price', 'currency_code', 'validity', 'status', 'created_by',
        'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note', 'review_checklist',
        'cancelled_by', 'cancelled_at', 'cancellation_reason',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:10',
            'limit_price' => 'decimal:12',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'review_checklist' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (TradeOrderInstruction $order): void {
            $original = $order->getOriginal('status');
            $dirty = array_keys($order->getDirty());
            $submit = $original === 'draft' && $order->status === 'in_review'
                && $order->submitted_at !== null
                && count(array_diff($dirty, ['status', 'submitted_at', 'updated_at'])) === 0;
            $review = $original === 'in_review' && in_array($order->status, ['approved', 'rejected'], true)
                && $order->reviewed_by !== null && $order->reviewed_by !== $order->created_by
                && $order->reviewed_at !== null && strlen(trim((string) $order->review_note)) >= 8
                && ($order->status !== 'approved' || (is_array($order->review_checklist) && collect(['mandate_scope', 'cash_or_holdings', 'risk_limits', 'market_conditions', 'compliance_screening', 'settlement_readiness'])->every(fn ($key): bool => ($order->review_checklist[$key] ?? false) === true)))
                && count(array_diff($dirty, ['status', 'reviewed_by', 'reviewed_at', 'review_note', 'review_checklist', 'updated_at'])) === 0;
            $cancel = in_array($original, ['draft', 'in_review', 'approved'], true) && $order->status === 'cancelled'
                && $order->cancelled_by !== null && $order->cancelled_at !== null
                && strlen(trim((string) $order->cancellation_reason)) >= 8
                && count(array_diff($dirty, ['status', 'cancelled_by', 'cancelled_at', 'cancellation_reason', 'updated_at'])) === 0;
            if (! $submit && ! $review && ! $cancel) {
                throw new LogicException('Trade order instructions may only change through controlled review or cancellation.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Trade order instructions are retained for audit and cannot be deleted.');
        });
    }

    public function traderProfile(): BelongsTo
    {
        return $this->belongsTo(TraderProfile::class, 'trader_profile_id');
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(TraderMandateAssignment::class, 'trader_mandate_assignment_id');
    }

    public function mandate(): BelongsTo
    {
        return $this->belongsTo(TradingMandate::class, 'trading_mandate_id');
    }

    public function portfolio(): BelongsTo
    {
        return $this->belongsTo(InvestmentPortfolio::class, 'portfolio_id');
    }

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(MarketInstrument::class, 'instrument_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function complianceClearances(): HasMany
    {
        return $this->hasMany(TradeOrderComplianceClearance::class, 'trade_order_instruction_id')->latest('assessed_at');
    }

    public function preTradeAssessments(): HasMany
    {
        return $this->hasMany(TradeOrderPreTradeAssessment::class, 'trade_order_instruction_id')->latest('assessed_at');
    }

    public function preTradeRiskAssessments(): HasMany
    {
        return $this->hasMany(TradeOrderPreTradeRiskAssessment::class, 'trade_order_instruction_id')->latest('assessed_at');
    }

    public function executionFills(): HasMany
    {
        return $this->hasMany(TradeExecutionFillReport::class, 'trade_order_instruction_id')->latest('executed_at');
    }
}
