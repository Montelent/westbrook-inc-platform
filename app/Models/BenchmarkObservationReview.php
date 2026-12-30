<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class BenchmarkObservationReview extends Model
{
    protected $fillable = [
        'uuid', 'benchmark_observation_id', 'decision', 'note', 'reviewed_by', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Benchmark observation reviews are immutable.'));
        static::deleting(fn () => throw new LogicException('Benchmark observation reviews are retained for audit.'));
    }

    public function observation(): BelongsTo
    {
        return $this->belongsTo(BenchmarkObservation::class, 'benchmark_observation_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
