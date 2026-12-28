<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class RiskLimit extends Model
{
    protected $fillable = [
        'uuid', 'metric_key', 'scope_type', 'scope_reference', 'threshold_value', 'unit',
        'currency_code', 'effective_from', 'effective_to', 'rationale', 'policy_reference',
        'status', 'revision_of_id', 'created_by', 'submitted_at', 'reviewed_by',
        'reviewed_at', 'review_note', 'retired_by', 'retired_at',
    ];

    protected function casts(): array
    {
        return [
            'threshold_value' => 'decimal:8',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'retired_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (RiskLimit $limit): void {
            if (in_array($limit->getOriginal('status'), ['rejected', 'retired'], true)) {
                throw new LogicException('Rejected and retired risk limits are immutable.');
            }

            if ($limit->getOriginal('status') === 'approved' && $limit->status !== 'retired') {
                throw new LogicException('Approved risk limit terms are immutable.');
            }
        });

        static::deleting(function (RiskLimit $limit): void {
            if (in_array($limit->status, ['approved', 'rejected', 'retired'], true)) {
                throw new LogicException('Approved, rejected and retired risk limits cannot be deleted.');
            }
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

    public function retirer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'retired_by');
    }

    public function revisionOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'revision_of_id');
    }

    public function revision(): HasOne
    {
        return $this->hasOne(self::class, 'revision_of_id');
    }
}
