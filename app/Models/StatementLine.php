<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class StatementLine extends Model
{
    protected $fillable = ['uuid', 'statement_import_id', 'line_number', 'transaction_date', 'value_date', 'external_reference', 'description', 'currency_code', 'amount', 'row_hash', 'status', 'reconciliation_id', 'matched_journal_line_id', 'matched_by', 'matched_at', 'exclusion_reason'];

    protected static function booted(): void
    {
        static::updating(function (StatementLine $line): void {
            $immutableFields = ['uuid', 'statement_import_id', 'line_number', 'transaction_date', 'value_date', 'external_reference', 'description', 'currency_code', 'amount', 'row_hash'];
            foreach ($immutableFields as $field) {
                if ($line->isDirty($field)) {
                    throw new LogicException('Imported statement source fields are immutable.');
                }
            }
            $originalReconciliationId = $line->getOriginal('reconciliation_id');
            if ($originalReconciliationId !== null && (int) $line->reconciliation_id !== (int) $originalReconciliationId) {
                throw new LogicException('A statement line cannot be moved to another reconciliation.');
            }
            if ($line->reconciliation_id === null || Reconciliation::query()->whereKey($line->reconciliation_id)->value('status') !== 'draft') {
                throw new LogicException('Statement line metadata can only change in a draft reconciliation.');
            }
        });
        static::deleting(fn () => throw new LogicException('Imported statement lines are immutable.'));
    }

    protected function casts(): array
    {
        return ['transaction_date' => 'date', 'value_date' => 'date', 'matched_at' => 'datetime'];
    }

    public function statementImport(): BelongsTo
    {
        return $this->belongsTo(StatementImport::class);
    }

    public function reconciliation(): BelongsTo
    {
        return $this->belongsTo(Reconciliation::class);
    }

    public function matchedJournalLine(): BelongsTo
    {
        return $this->belongsTo(JournalLine::class, 'matched_journal_line_id');
    }

    public function matcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_by');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }
}
