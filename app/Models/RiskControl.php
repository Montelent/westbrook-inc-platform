<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
