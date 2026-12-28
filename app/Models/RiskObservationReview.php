<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class RiskObservationReview extends Model
{
    public $timestamps = false;

    protected $fillable = ['risk_observation_id', 'status', 'note', 'reviewed_by', 'reviewed_at', 'created_at'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Risk observation review events are append-only.');
        });
        static::deleting(function (): void {
            throw new LogicException('Risk observation review events are append-only.');
        });
    }

    public function observation(): BelongsTo
    {
        return $this->belongsTo(RiskObservation::class, 'risk_observation_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
