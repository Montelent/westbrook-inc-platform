<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class TraderMandateAssignment extends Model
{
    protected $fillable = [
        'uuid', 'trader_profile_id', 'trading_mandate_id', 'portfolio_id', 'effective_from', 'effective_to', 'status',
        'created_by', 'updated_by', 'update_note', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note',
        'revoked_by', 'revoked_at', 'revocation_reason',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_to' => 'date',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (TraderMandateAssignment $assignment): void {
            $original = $assignment->getOriginal('status');
            $dirty = array_keys($assignment->getDirty());
            $draftEdit = $original === 'draft' && $assignment->status === 'draft'
                && $assignment->updated_by === $assignment->created_by
                && strlen(trim((string) $assignment->update_note)) >= 8
                && count(array_diff($dirty, ['trader_profile_id', 'trading_mandate_id', 'effective_from', 'effective_to', 'updated_by', 'update_note', 'updated_at'])) === 0;
            $submit = $original === 'draft' && $assignment->status === 'in_review'
                && $assignment->submitted_at !== null
                && count(array_diff($dirty, ['status', 'submitted_at', 'updated_at'])) === 0;
            $review = $original === 'in_review' && in_array($assignment->status, ['active', 'rejected'], true)
                && $assignment->reviewed_by !== null && $assignment->reviewed_by !== $assignment->created_by
                && $assignment->reviewed_at !== null && strlen(trim((string) $assignment->review_note)) >= 8
                && count(array_diff($dirty, ['status', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_at'])) === 0;
            $revoke = $original === 'active' && $assignment->status === 'revoked'
                && $assignment->revoked_by !== null && $assignment->revoked_by !== $assignment->created_by
                && $assignment->revoked_at !== null && strlen(trim((string) $assignment->revocation_reason)) >= 8
                && count(array_diff($dirty, ['status', 'revoked_by', 'revoked_at', 'revocation_reason', 'updated_at'])) === 0;
            if ($review && $assignment->status === 'active') {
                $profile = TraderProfile::query()->find($assignment->trader_profile_id);
                $mandate = TradingMandate::query()->find($assignment->trading_mandate_id);
                $portfolio = InvestmentPortfolio::query()->find($assignment->portfolio_id);
                if ($profile?->status !== 'approved' || $mandate?->status !== 'approved' || $portfolio?->status !== 'active'
                    || $assignment->effective_from->lt($mandate->effective_from)
                    || ($mandate->effective_to !== null && ($assignment->effective_to === null || $assignment->effective_to->gt($mandate->effective_to)))) {
                    throw new LogicException('An active assignment requires an approved trader profile and mandate within the mandate dates.');
                }
                $end = $assignment->effective_to?->toDateString() ?? '9999-12-31';
                $overlap = static::query()->where('id', '<>', $assignment->id)
                    ->where('trader_profile_id', $assignment->trader_profile_id)
                    ->where('trading_mandate_id', $assignment->trading_mandate_id)
                    ->where('status', 'active')
                    ->whereDate('effective_from', '<=', $end)
                    ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $assignment->effective_from->toDateString()))
                    ->exists();
                if ($overlap) {
                    throw new LogicException('Overlapping active trader mandate assignments are not allowed.');
                }
            }
            if (! $draftEdit && ! $submit && ! $review && ! $revoke) {
                throw new LogicException('Trader mandate assignments may only change through controlled workflow transitions.');
            }
        });
        static::deleting(function (): void {
            throw new LogicException('Trader mandate assignments are retained for audit and cannot be deleted.');
        });
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(TraderProfile::class, 'trader_profile_id');
    }

    public function mandate(): BelongsTo
    {
        return $this->belongsTo(TradingMandate::class, 'trading_mandate_id');
    }

    public function portfolio(): BelongsTo
    {
        return $this->belongsTo(InvestmentPortfolio::class, 'portfolio_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
