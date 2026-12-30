<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class TradeOrderPreTradeAssessment extends Model
{
    protected $fillable = [
        'uuid', 'trade_order_instruction_id', 'decision', 'reason_code', 'summary',
        'requested_quantity', 'reference_price', 'estimated_order_amount',
        'verified_available_amount', 'verified_available_quantity', 'currency_code',
        'source_evidence', 'assessed_by', 'assessed_at',
    ];

    protected function casts(): array
    {
        return [
            'requested_quantity' => 'decimal:10',
            'reference_price' => 'decimal:12',
            'estimated_order_amount' => 'decimal:10',
            'verified_available_amount' => 'decimal:10',
            'verified_available_quantity' => 'decimal:10',
            'source_evidence' => 'array',
            'assessed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Pre-trade assessments are immutable.'));
        static::deleting(fn () => throw new LogicException('Pre-trade assessments are retained for audit.'));
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(TradeOrderInstruction::class, 'trade_order_instruction_id');
    }

    public function assessor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessed_by');
    }
}
