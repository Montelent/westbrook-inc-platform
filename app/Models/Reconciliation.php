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
        static::creating(function (Reconciliation $reconciliation): void {
            if ($reconciliation->status !== 'draft' || $reconciliation->prepared_by === null) {
                throw new LogicException('Reconciliations must be created as drafts with a preparer.');
            }
        });
        static::updating(function (Reconciliation $reconciliation): void {
            if ($reconciliation->getOriginal('status') === 'approved') {
                throw new LogicException('Approved reconciliations are immutable.');
            }
            foreach (['uuid', 'bank_account_id', 'start_date', 'end_date', 'prepared_by'] as $field) {
                if ($reconciliation->isDirty($field)) {
                    throw new LogicException('Reconciliation identity and scope are immutable.');
                }
            }
            if (! $reconciliation->isDirty('status')) {
                throw new LogicException('Reconciliation updates must be state transitions.');
            }
            $allowedDirty = ['status', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_at'];
            foreach (array_keys($reconciliation->getDirty()) as $field) {
                if (! in_array($field, $allowedDirty, true)) {
                    throw new LogicException('Only reconciliation workflow fields may be changed.');
                }
            }
            $oldStatus = $reconciliation->getOriginal('status');
            if ($reconciliation->status === 'in_review') {
                if ($oldStatus !== 'draft' || $reconciliation->submitted_at === null || $reconciliation->reviewed_by !== null || $reconciliation->reviewed_at !== null || $reconciliation->review_note !== null || $reconciliation->statementLines()->where('status', 'unmatched')->exists() || ! $reconciliation->statementLines()->exists()) {
                    throw new LogicException('Submission requires all statement lines to be resolved.');
                }
            } elseif ($reconciliation->status === 'approved') {
                if ($oldStatus !== 'in_review' || $reconciliation->reviewed_by === null || $reconciliation->reviewed_by === $reconciliation->prepared_by || $reconciliation->reviewed_at === null || mb_strlen(trim((string) $reconciliation->review_note)) < 8 || $reconciliation->statementLines()->where('status', 'unmatched')->exists()) {
                    throw new LogicException('Approval requires independent review and a resolved reconciliation.');
                }
            } elseif ($reconciliation->status === 'draft') {
                if ($oldStatus !== 'in_review' || $reconciliation->reviewed_by === null || $reconciliation->reviewed_by === $reconciliation->prepared_by || $reconciliation->reviewed_at === null || mb_strlen(trim((string) $reconciliation->review_note)) < 8) {
                    throw new LogicException('Returning a reconciliation requires independent review and a reason.');
                }
            } else {
                throw new LogicException('Invalid reconciliation state transition.');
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
