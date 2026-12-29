<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class TraderActivityRecord extends Model
{
    protected $fillable = [
        'uuid', 'activity_code', 'trader_profile_id', 'trader_mandate_assignment_id', 'trading_mandate_id',
        'trade_date', 'executed_at', 'instrument_name', 'instrument_code', 'side', 'quantity',
        'execution_price', 'currency_code', 'broker_reference', 'source_type', 'source_reference', 'source_note',
        'status', 'created_by', 'updated_by', 'update_note', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected function casts(): array
    {
        return [
            'trade_date' => 'date',
            'executed_at' => 'datetime',
            'quantity' => 'decimal:8',
            'execution_price' => 'decimal:8',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (TraderActivityRecord $record): void {
            $original = $record->getOriginal('status');
            $dirty = array_keys($record->getDirty());
            $draftEdit = $original === 'draft' && $record->status === 'draft'
                && $record->updated_by === $record->created_by
                && strlen(trim((string) $record->update_note)) >= 8
                && count(array_diff($dirty, [
                    'trade_date', 'executed_at', 'instrument_name', 'instrument_code', 'side', 'quantity',
                    'execution_price', 'currency_code', 'broker_reference', 'source_type', 'source_reference',
                    'source_note', 'updated_by', 'update_note', 'updated_at',
                ])) === 0;
            $submit = $original === 'draft' && $record->status === 'in_review'
                && $record->submitted_at !== null
                && count(array_diff($dirty, ['status', 'submitted_at', 'updated_at'])) === 0;
            $review = $original === 'in_review' && in_array($record->status, ['verified', 'rejected'], true)
                && $record->reviewed_by !== null && $record->reviewed_by !== $record->created_by
                && $record->reviewed_at !== null && strlen(trim((string) $record->review_note)) >= 8
                && count(array_diff($dirty, ['status', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_at'])) === 0;

            if (! $draftEdit && ! $submit && ! $review) {
                throw new LogicException('Trader activity records may only change through controlled workflow transitions.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Trader activity records are retained for audit and cannot be deleted.');
        });
    }

    public function profile(): BelongsTo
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
