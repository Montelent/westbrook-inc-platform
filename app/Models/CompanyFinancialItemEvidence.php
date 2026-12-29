<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class CompanyFinancialItemEvidence extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'uuid', 'company_financial_item_id', 'disk', 'storage_path', 'original_filename',
        'mime_type', 'file_size', 'sha256', 'uploaded_by', 'created_at',
    ];

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Company financial evidence metadata is immutable.');
        });

        static::deleting(function (): never {
            throw new LogicException('Company financial evidence metadata cannot be deleted.');
        });
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(CompanyFinancialItem::class, 'company_financial_item_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
