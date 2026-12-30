<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PortfolioValuationReview extends Model
{
    protected $fillable = [
        'uuid', 'valuation_run_id', 'decision', 'note', 'reviewed_by', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Portfolio valuation reviews are immutable.'));
        static::deleting(fn () => throw new LogicException('Portfolio valuation reviews are retained for audit.'));
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PortfolioValuationRun::class, 'valuation_run_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
