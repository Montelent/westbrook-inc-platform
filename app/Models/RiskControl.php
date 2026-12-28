<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class RiskControl extends Model
{
    protected $fillable = [
        'uuid', 'control_key', 'version', 'name', 'description', 'metric_key', 'measurement_unit',
        'comparator', 'threshold', 'currency_code', 'scope_type', 'scope_reference',
        'effective_from', 'effective_to', 'status', 'supersedes_id', 'idempotency_key', 'payload_hash',
        'created_by', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note',
        'retired_by', 'retired_at', 'retirement_reason',
    ];

    protected function casts(): array
    {
        return [
            'threshold' => 'decimal:8',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'retired_at' => 'datetime',
        ];
    }


    protected static function booted(): void
    {
        static::updating(function (RiskControl $control): void {
            $originalStatus = $control->getOriginal('status');
            $dirty = array_keys($control->getDirty());
            $allowedSubmit = $originalStatus === 'draft'
                && $control->status === 'in_review'
                && $control->getOriginal('submitted_at') === null
                && $control->submitted_at !== null
                && count(array_diff($dirty, ['status', 'submitted_at', 'updated_at'])) === 0;
            $allowedReview = $originalStatus === 'in_review'
                && in_array($control->status, ['approved', 'rejected'], true)
                && $control->reviewed_by !== null
                && $control->reviewed_by !== $control->created_by
                && $control->reviewed_at !== null
                && strlen(trim((string) $control->review_note)) >= 8
                && count(array_diff($dirty, ['status', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_at'])) === 0;
            $allowedRetirement = $originalStatus === 'approved'
                && $control->status === 'retired'
                && $control->retired_by !== null
                && $control->retired_by !== $control->created_by
                && $control->retired_at !== null
                && strlen(trim((string) $control->retirement_reason)) >= 8
                && count(array_diff($dirty, ['status', 'retired_by', 'retired_at', 'retirement_reason', 'updated_at'])) === 0;
            if (! $allowedSubmit && ! $allowedReview && ! $allowedRetirement) {
                throw new LogicException('Risk controls may only change through validated workflow transitions.');
            }
        });
        static::deleting(function (): void {
            throw new LogicException('Risk controls are retained for audit and cannot be deleted.');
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

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    public function observations(): HasMany
    {
        return $this->hasMany(RiskObservation::class)->orderByDesc('observed_at');
    }
}
