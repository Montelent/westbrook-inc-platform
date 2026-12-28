<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class TradingMandate extends Model
{
    protected $fillable = [
        'uuid', 'mandate_code', 'name', 'description', 'strategy_reference', 'permitted_instruments',
        'effective_from', 'effective_to', 'status', 'created_by', 'updated_by', 'update_note', 'submitted_at', 'reviewed_by',
        'reviewed_at', 'review_note', 'retired_by', 'retired_at', 'retirement_reason',
    ];

    protected function casts(): array
    {
        return [
            'permitted_instruments' => 'array',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'retired_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (TradingMandate $mandate): void {
            $original = $mandate->getOriginal('status');
            $dirty = array_keys($mandate->getDirty());
            $draftEdit = $original === 'draft' && $mandate->status === 'draft'
                && $mandate->updated_by === $mandate->created_by
                && strlen(trim((string) $mandate->update_note)) >= 8
                && count(array_diff($dirty, ['name', 'description', 'strategy_reference', 'permitted_instruments', 'effective_from', 'effective_to', 'updated_by', 'update_note', 'updated_at'])) === 0;
            $submit = $original === 'draft' && $mandate->status === 'in_review'
                && $mandate->submitted_at !== null
                && count(array_diff($dirty, ['status', 'submitted_at', 'updated_at'])) === 0;
            $review = $original === 'in_review' && in_array($mandate->status, ['approved', 'rejected'], true)
                && $mandate->reviewed_by !== null && $mandate->reviewed_by !== $mandate->created_by
                && $mandate->reviewed_at !== null && strlen(trim((string) $mandate->review_note)) >= 8
                && count(array_diff($dirty, ['status', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_at'])) === 0;
            $retire = $original === 'approved' && $mandate->status === 'retired'
                && $mandate->retired_by !== null && $mandate->retired_by !== $mandate->created_by
                && $mandate->retired_at !== null && strlen(trim((string) $mandate->retirement_reason)) >= 8
                && $mandate->assignments()->where('status', 'active')->doesntExist()
                && count(array_diff($dirty, ['status', 'retired_by', 'retired_at', 'retirement_reason', 'updated_at'])) === 0;
            if (! $draftEdit && ! $submit && ! $review && ! $retire) {
                throw new LogicException('Trading mandates may only change through controlled workflow transitions.');
            }
        });
        static::deleting(function (): void {
            throw new LogicException('Trading mandates are retained for audit and cannot be deleted.');
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TraderMandateAssignment::class);
    }
}
