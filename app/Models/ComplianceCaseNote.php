<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ComplianceCaseNote extends Model
{
    public $timestamps = false;

    protected $fillable = ['uuid', 'compliance_case_id', 'author_id', 'note_type', 'body', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Compliance case notes are append-only and cannot be changed.');
        });
        static::deleting(function (): void {
            throw new LogicException('Compliance case notes are append-only and cannot be deleted.');
        });
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(ComplianceCase::class, 'compliance_case_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
