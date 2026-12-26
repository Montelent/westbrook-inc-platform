<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class StatementLine extends Model
{
    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Imported statement lines are immutable.'));
        static::deleting(fn () => throw new LogicException('Imported statement lines are immutable.'));
    }

    protected $fillable = ['uuid', 'statement_import_id', 'line_number', 'transaction_date', 'value_date', 'external_reference', 'description', 'currency_code', 'amount', 'row_hash', 'status'];

    protected function casts(): array
    {
        return ['transaction_date' => 'date', 'value_date' => 'date'];
    }

    public function statementImport(): BelongsTo
    {
        return $this->belongsTo(StatementImport::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }
}
