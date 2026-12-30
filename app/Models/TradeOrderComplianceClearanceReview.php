<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class TradeOrderComplianceClearanceReview extends Model
{
    protected $fillable = [
        'uuid', 'compliance_clearance_id', 'decision', 'note', 'reviewed_by', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Trade compliance clearance reviews are immutable.'));
        static::deleting(fn () => throw new LogicException('Trade compliance clearance reviews are retained for audit.'));
    }

    public function clearance(): BelongsTo
    {
        return $this->belongsTo(TradeOrderComplianceClearance::class, 'compliance_clearance_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
