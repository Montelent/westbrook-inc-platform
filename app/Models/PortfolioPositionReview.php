<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PortfolioPositionReview extends Model
{
    protected $fillable = [
        'uuid', 'position_snapshot_id', 'decision', 'note', 'reviewed_by', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Portfolio position reviews are immutable.'));
        static::deleting(fn () => throw new \LogicException('Portfolio position reviews are retained for audit and cannot be deleted.'));
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(PortfolioPositionSnapshot::class, 'position_snapshot_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
