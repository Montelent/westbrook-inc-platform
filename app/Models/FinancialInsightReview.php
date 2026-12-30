<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class FinancialInsightReview extends Model
{
    protected $fillable = [
        'uuid', 'financial_insight_draft_id', 'decision', 'note', 'reviewed_by', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Financial insight reviews are immutable.'));
        static::deleting(fn () => throw new LogicException('Financial insight reviews are retained for audit.'));
    }

    public function draft(): BelongsTo
    {
        return $this->belongsTo(FinancialInsightDraft::class, 'financial_insight_draft_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
