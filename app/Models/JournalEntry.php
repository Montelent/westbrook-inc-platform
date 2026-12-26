<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class JournalEntry extends Model
{
    protected $fillable = ['uuid', 'entry_number', 'description', 'effective_date', 'period_id', 'status', 'idempotency_key', 'payload_hash', 'source_type', 'source_reference', 'created_by', 'posted_by', 'posted_at', 'reversal_of_id'];

    protected function casts(): array
    {
        return ['effective_date' => 'date', 'posted_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (JournalEntry $entry): void {
            if ($entry->getOriginal('status') === 'posted') {
                throw new LogicException('Posted journal entries are immutable. Create a reversal instead.');
            }
        });
        static::deleting(function (JournalEntry $entry): void {
            if ($entry->status === 'posted') {
                throw new LogicException('Posted journal entries cannot be deleted.');
            }
        });
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(LedgerPeriod::class, 'period_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }
}
