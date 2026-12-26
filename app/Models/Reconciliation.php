<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Reconciliation extends Model
{
    protected $fillable = ['uuid', 'bank_account_id', 'start_date', 'end_date', 'status', 'prepared_by', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note'];

    protected static function booted(): void
    {
        static::updating(function (Reconciliation $reconciliation): void {
            if ($reconciliation->getOriginal('status') === 'approved') {
                throw new LogicException('Approved reconciliations are immutable.');
            }
            foreach (['uuid', 'bank_account_id', 'start_date', 'end_date', 'prepared_by'] as $field) {
                if ($reconciliation->isDirty($field)) {
                    throw new LogicException('Reconciliation identity and scope are immutable.');
                }
            }
            if ($reconciliation->isDirty('status')) {
                $oldStatus = $reconciliation->getOriginal('status');
                if ($reconciliation->status === 'in_review') {
                    if ($oldStatus !== 'draft' || ! $reconciliation->submitted_at || $reconciliation->statementLines()->where('status', 'unmatched')->exists()) {
                        throw new LogicException('Submission requires a resolved draft reconciliation.');
                    }
                } elseif ($reconciliation->status === 'approved') {
                    if ($oldStatus !== 'in_review' || ! $reconciliation->reviewed_by || $reconciliation->reviewed_by === $reconciliation->prepared_by || mb_strlen(trim((string) $reconciliation->review_note)) < 8 || $reconciliation->statementLines()->where('status', 'unmatched')->exists()) {
                        throw new LogicException('Approval requires independent review and a resolved reconciliation.');
                    }
                } elseif ($reconciliation->status === 'draft') {
                    if ($oldStatus === 'in_review' && (! $reconciliation->reviewed_by || $reconciliation->reviewed_by === $reconciliation->prepared_by || mb_strlen(trim((string) $reconciliation->review_note)) < 8)) {
                        throw new LogicException('Returning a reconciliation requires independent review and a reason.');
                    }
                } else {
                    throw new LogicException('Invalid reconciliation status transition.');
                }
            }
        });
        static::deleting(fn () => throw new LogicException('Reconciliation records cannot be deleted.'));
    }

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function statementLines(): HasMany
    {
        return $this->hasMany(StatementLine::class);
    }
}
