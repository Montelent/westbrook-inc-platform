<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class BenchmarkObservation extends Model
{
    protected $fillable = [
        'uuid', 'benchmark_id', 'as_of_date', 'index_level', 'source_type',
        'source_reference', 'payload_hash', 'recorded_by', 'received_at',
    ];

    protected function casts(): array
    {
        return ['as_of_date' => 'date', 'index_level' => 'decimal:12', 'received_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Benchmark observations are immutable.'));
        static::deleting(fn () => throw new LogicException('Benchmark observations are retained for audit.'));
    }

    public function benchmark(): BelongsTo
    {
        return $this->belongsTo(BenchmarkIndex::class, 'benchmark_id');
    }

    public function review(): HasOne
    {
        return $this->hasOne(BenchmarkObservationReview::class, 'benchmark_observation_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
