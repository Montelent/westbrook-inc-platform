<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BenchmarkIndex extends Model
{
    protected $fillable = [
        'uuid', 'benchmark_code', 'name', 'benchmark_type', 'currency_code',
        'provider_name', 'methodology_reference', 'status', 'created_by',
    ];

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function observations(): HasMany
    {
        return $this->hasMany(BenchmarkObservation::class, 'benchmark_id');
    }
}
