<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class TradeExecutionSettlementReview extends Model
{
    protected $fillable = [
        'uuid', 'settlement_report_id', 'decision', 'note', 'reviewed_by', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Settlement reviews are immutable.'));
        static::deleting(fn () => throw new LogicException('Settlement reviews are retained for audit.'));
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(TradeExecutionSettlementReport::class, 'settlement_report_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
