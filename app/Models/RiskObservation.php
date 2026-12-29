<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class RiskObservation extends Model
{
    protected $fillable = [
        'uuid', 'metric_key', 'scope_type', 'scope_reference', 'observed_value', 'unit',
        'currency_code', 'observed_at', 'severity_label', 'source_type', 'source_reference',
        'description', 'status', 'resolution_note', 'resolved_by', 'resolved_at', 'created_by',
    ];

    protected function casts(): array
    {
        return ['observed_value' => 'decimal:8', 'observed_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    protected static function booted(): void
    {
        static::updating(function (RiskObservation $observation): void {
            $immutable = [
                'uuid', 'metric_key', 'scope_type', 'scope_reference', 'observed_value', 'unit',
                'currency_code', 'observed_at', 'severity_label', 'source_type', 'source_reference',
                'description', 'created_by',
            ];

            foreach ($immutable as $field) {
                if ($observation->isDirty($field)) {
                    throw new LogicException('Risk observation facts are immutable.');
                }
            }
        });

        static::deleting(fn () => throw new LogicException('Risk observations are retained and cannot be deleted.'));
    }
}
