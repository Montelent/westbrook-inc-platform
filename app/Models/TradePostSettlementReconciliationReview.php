<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class TradePostSettlementReconciliationReview extends Model
{
    protected $fillable = [
        'uuid', 'post_settlement_reconciliation_id', 'decision', 'note', 'reviewed_by', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Post-settlement reconciliation reviews are immutable.'));
        static::deleting(fn () => throw new LogicException('Post-settlement reconciliation reviews are retained for audit.'));
    }

    public function reconciliation(): BelongsTo
    {
        return $this->belongsTo(TradePostSettlementReconciliation::class, 'post_settlement_reconciliation_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
