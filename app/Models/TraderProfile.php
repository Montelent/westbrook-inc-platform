<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class TraderProfile extends Model
{
    protected $fillable = [
        'uuid', 'trader_code', 'user_id', 'specialization', 'experience_summary', 'strategy_description',
        'status', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_by', 'update_note',
        'suspended_by', 'suspended_at', 'suspension_reason',
    ];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'suspended_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (TraderProfile $profile): void {
            $original = $profile->getOriginal('status');
            $dirty = array_keys($profile->getDirty());
            $draftEdit = $original === 'draft' && $profile->status === 'draft'
                && $profile->updated_by === $profile->user_id
                && strlen(trim((string) $profile->update_note)) >= 8
                && count(array_diff($dirty, ['specialization', 'experience_summary', 'strategy_description', 'updated_by', 'update_note', 'updated_at'])) === 0;
            $submit = $original === 'draft' && $profile->status === 'in_review'
                && $profile->submitted_at !== null
                && count(array_diff($dirty, ['status', 'submitted_at', 'updated_at'])) === 0;
            $revise = $original === 'rejected' && $profile->status === 'draft'
                && $profile->updated_by === $profile->user_id
                && strlen(trim((string) $profile->update_note)) >= 8
                && $profile->uuid === $profile->getOriginal('uuid')
                && $profile->trader_code === $profile->getOriginal('trader_code')
                && $profile->user_id === $profile->getOriginal('user_id')
                && count(array_diff($dirty, ['status', 'specialization', 'experience_summary', 'strategy_description', 'updated_by', 'update_note', 'updated_at'])) === 0;
            $review = $original === 'in_review' && in_array($profile->status, ['approved', 'rejected'], true)
                && $profile->reviewed_by !== null && $profile->reviewed_by !== $profile->user_id
                && $profile->reviewed_at !== null && strlen(trim((string) $profile->review_note)) >= 8
                && count(array_diff($dirty, ['status', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_at'])) === 0;
            $suspend = $original === 'approved' && $profile->status === 'suspended'
                && $profile->suspended_by !== null && $profile->suspended_by !== $profile->user_id
                && $profile->suspended_at !== null && strlen(trim((string) $profile->suspension_reason)) >= 8
                && count(array_diff($dirty, ['status', 'suspended_by', 'suspended_at', 'suspension_reason', 'updated_at'])) === 0;
            if (! $draftEdit && ! $submit && ! $revise && ! $review && ! $suspend) {
                throw new LogicException('Trader profiles may only change through controlled workflow transitions.');
            }
        });
        static::deleting(function (): void {
            throw new LogicException('Trader profiles are retained for audit and cannot be deleted.');
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TraderMandateAssignment::class);
    }
}
