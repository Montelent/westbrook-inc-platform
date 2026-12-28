<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class RiskObservationVerification extends Model
{
    public $timestamps = false;

    protected $fillable = ['risk_observation_id', 'verified_by', 'verification_note', 'verified_at', 'created_at'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Risk observation verification records are append-only.');
        });
        static::deleting(function (): void {
            throw new LogicException('Risk observation verification records are append-only.');
        });
    }

    public function observation(): BelongsTo
    {
        return $this->belongsTo(RiskObservation::class, 'risk_observation_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
