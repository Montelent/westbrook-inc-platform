<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class StatementImport extends Model
{
    protected $hidden = ['storage_path', 'file_sha256'];

    protected $fillable = ['uuid', 'bank_account_id', 'period_start', 'period_end', 'original_filename', 'storage_path', 'file_sha256', 'record_count', 'status', 'imported_by', 'imported_at'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Imported statement records are immutable.'));
        static::deleting(fn () => throw new LogicException('Imported statement records are immutable.'));
    }

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'imported_at' => 'datetime'];
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StatementLine::class);
    }
}
