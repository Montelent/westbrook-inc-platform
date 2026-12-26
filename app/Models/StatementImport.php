<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StatementImport extends Model
{
    protected $hidden = ['storage_path', 'file_sha256'];
    protected $fillable = ['uuid', 'bank_account_id', 'period_start', 'period_end', 'original_filename', 'storage_path', 'file_sha256', 'record_count', 'status', 'imported_by', 'imported_at'];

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
