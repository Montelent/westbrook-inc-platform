<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class CompanyFinancialItem extends Model
{
    protected $fillable = [
        'uuid', 'item_type', 'category', 'description', 'effective_date', 'period_id',
        'currency_code', 'amount', 'primary_account_id', 'counter_account_id',
        'source_reference', 'status', 'idempotency_key', 'payload_hash', 'created_by', 'revision_of_id',
        'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note', 'cancelled_by', 'cancelled_at', 'cancellation_reason', 'journal_entry_id',
    ];

    protected function casts(): array
    {
        return ['effective_date' => 'date', 'amount' => 'decimal:8', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (CompanyFinancialItem $item): void {
            $originalStatus = $item->getOriginal('status');
            if (in_array($originalStatus, ['posted', 'cancelled'], true)) {
                throw new LogicException('Posted or cancelled company financial items are immutable.');
            }
            $dirty = array_keys($item->getDirty());
            $allowedDraftSubmit = $originalStatus === 'draft'
                && $item->status === 'in_review'
                && $item->getOriginal('submitted_at') === null
                && $item->submitted_at !== null
                && count(array_diff($dirty, ['status', 'submitted_at', 'updated_at'])) === 0;
            $allowedCancellation = in_array($originalStatus, ['draft', 'rejected'], true)
                && $item->status === 'cancelled'
                && $item->cancelled_by !== null
                && $item->cancelled_at !== null
                && strlen(trim((string) $item->cancellation_reason)) >= 8
                && count(array_diff($dirty, ['status', 'cancelled_by', 'cancelled_at', 'cancellation_reason', 'updated_at'])) === 0;
            $allowedReview = $originalStatus === 'in_review'
                && in_array($item->status, ['approved', 'rejected'], true)
                && $item->reviewed_by !== null
                && $item->reviewed_by !== $item->created_by
                && $item->reviewed_at !== null
                && strlen(trim((string) $item->review_note)) >= 8
                && count(array_diff($dirty, ['status', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_at'])) === 0;
            if ($allowedDraftSubmit || $allowedCancellation || $allowedReview) {
                return;
            }
            if (in_array($originalStatus, ['draft', 'in_review', 'rejected'], true)) {
                throw new LogicException('Company financial items may only change through their validated workflow transitions.');
            }
            if ($originalStatus === 'approved') {
                $dirty = array_keys($item->getDirty());
                $attachingJournal = $item->status === 'approved'
                    && $item->getOriginal('journal_entry_id') === null
                    && $item->journal_entry_id !== null
                    && count(array_diff($dirty, ['journal_entry_id', 'updated_at'])) === 0;
                $confirmingPost = $item->status === 'posted'
                    && $item->getOriginal('journal_entry_id') !== null
                    && $item->journal_entry_id === $item->getOriginal('journal_entry_id')
                    && count(array_diff($dirty, ['status', 'updated_at'])) === 0;
                if (! $attachingJournal && ! $confirmingPost) {
                    throw new LogicException('Approved company financial items only allow one journal link and confirmation of that journal posting.');
                }
            }
        });
        static::deleting(function (CompanyFinancialItem $item): void {
            if (in_array($item->status, ['approved', 'posted', 'cancelled'], true)) {
                throw new LogicException('Approved, posted or cancelled company financial items cannot be deleted.');
            }
        });
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(LedgerPeriod::class, 'period_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function primaryAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'primary_account_id');
    }

    public function counterAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'counter_account_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function revisionOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'revision_of_id');
    }

    public function revision(): HasOne
    {
        return $this->hasOne(self::class, 'revision_of_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(CompanyFinancialItemEvidence::class, 'company_financial_item_id')->orderBy('created_at');
    }
}
