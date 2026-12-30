<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class TradeOrderComplianceClearance extends Model
{
    protected $fillable = [
        'uuid', 'trade_order_instruction_id', 'screening_type', 'decision', 'source_type',
        'source_reference', 'findings_summary', 'payload_hash', 'valid_until', 'assessed_by', 'assessed_at',
    ];

    protected function casts(): array
    {
        return ['valid_until' => 'datetime', 'assessed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Trade compliance clearance evidence is immutable.'));
        static::deleting(fn () => throw new LogicException('Trade compliance clearance evidence is retained for audit.'));
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(TradeOrderInstruction::class, 'trade_order_instruction_id');
    }

    public function assessor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessed_by');
    }

    public function review(): HasOne
    {
        return $this->hasOne(TradeOrderComplianceClearanceReview::class, 'compliance_clearance_id');
    }
}
