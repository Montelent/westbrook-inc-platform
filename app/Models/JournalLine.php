<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class JournalLine extends Model
{
    protected $fillable = ['uuid', 'journal_entry_id', 'ledger_account_id', 'line_number', 'currency_code', 'description', 'debit', 'credit'];

    protected static function booted(): void
    {
        $guardPostedEntry = function (JournalLine $line): void {
            if ($line->entry()->where('status', 'posted')->exists()) {
                throw new LogicException('Lines on posted journal entries are immutable.');
            }
        };

        static::creating($guardPostedEntry);
        static::updating($guardPostedEntry);
        static::deleting($guardPostedEntry);
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }
}
