<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class CurrencyExchangeRate extends Model
{
    protected $fillable = [
        'uuid', 'base_currency_code', 'quote_currency_code', 'rate', 'effective_at', 'source_type', 'source_reference',
        'source_note', 'status', 'created_by', 'updated_by', 'update_note', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:12',
            'effective_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (CurrencyExchangeRate $rate): void {
            $original = $rate->getOriginal('status');
            $dirty = array_keys($rate->getDirty());
            $draftEdit = $original === 'draft' && $rate->status === 'draft'
                && $rate->updated_by === $rate->created_by
                && strlen(trim((string) $rate->update_note)) >= 8
                && count(array_diff($dirty, [
                    'base_currency_code', 'quote_currency_code', 'rate', 'effective_at', 'source_type',
                    'source_reference', 'source_note', 'updated_by', 'update_note', 'updated_at',
                ])) === 0;
            $submit = $original === 'draft' && $rate->status === 'in_review'
                && $rate->submitted_at !== null
                && count(array_diff($dirty, ['status', 'submitted_at', 'updated_at'])) === 0;
            $review = $original === 'in_review' && in_array($rate->status, ['verified', 'rejected'], true)
                && $rate->reviewed_by !== null && $rate->reviewed_by !== $rate->created_by
                && $rate->reviewed_at !== null && strlen(trim((string) $rate->review_note)) >= 8
                && count(array_diff($dirty, ['status', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_at'])) === 0;

            if (! $draftEdit && ! $submit && ! $review) {
                throw new LogicException('FX reference rates may only change through controlled workflow transitions.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('FX reference-rate records are retained for audit and cannot be deleted.');
        });
    }

    public function baseCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'base_currency_code', 'code');
    }

    public function quoteCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'quote_currency_code', 'code');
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
