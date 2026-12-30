<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class TradeExecutionStatementMatchReview extends Model
{
    protected $fillable = [
        'uuid', 'statement_match_id', 'decision', 'note', 'reviewed_by', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Statement match reviews are immutable.'));
        static::deleting(fn () => throw new LogicException('Statement match reviews are retained for audit.'));
    }

    public function statementMatch(): BelongsTo
    {
        return $this->belongsTo(TradeExecutionStatementMatch::class, 'statement_match_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
