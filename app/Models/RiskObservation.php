<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class RiskObservation extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'uuid', 'risk_control_id', 'observed_value', 'measurement_unit', 'currency_code',
        'scope_type', 'scope_reference', 'source_type', 'verification_status',
        'source_reference', 'observed_at', 'notes', 'is_exception', 'recorded_by', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'observed_value' => 'decimal:8',
            'observed_at' => 'datetime',
            'created_at' => 'datetime',
            'is_exception' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Risk observations are append-only and cannot be changed.');
        });
        static::deleting(function (): void {
            throw new LogicException('Risk observations are append-only and cannot be deleted.');
        });
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(RiskObservationReview::class, 'risk_observation_id')->orderByDesc('id');
    }

    public function control(): BelongsTo
    {
        return $this->belongsTo(RiskControl::class, 'risk_control_id');
    }

    public function verification(): HasOne
    {
        return $this->hasOne(RiskObservationVerification::class, 'risk_observation_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
