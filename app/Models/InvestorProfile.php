<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvestorProfile extends Model
{
    protected $fillable = [
        'uuid', 'investor_code', 'user_id', 'investor_type', 'legal_name', 'organisation_name',
        'country_code', 'contact_phone', 'status', 'submitted_at', 'reviewed_by', 'reviewed_at',
        'review_note', 'updated_by', 'update_note', 'suspended_by', 'suspended_at', 'suspension_reason',
    ];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'suspended_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (InvestorProfile $profile): void {
            $original = $profile->getOriginal('status');
            $dirty = array_keys($profile->getDirty());
            $draftEdit = $original === 'draft' && $profile->status === 'draft'
                && $profile->updated_by === $profile->user_id
                && strlen(trim((string) $profile->update_note)) >= 8
                && count(array_diff($dirty, ['investor_type', 'legal_name', 'organisation_name', 'country_code', 'contact_phone', 'updated_by', 'update_note', 'updated_at'])) === 0;
            $submit = $original === 'draft' && $profile->status === 'in_review'
                && $profile->submitted_at !== null
                && count(array_diff($dirty, ['status', 'submitted_at', 'updated_at'])) === 0;
            $revise = $original === 'rejected' && $profile->status === 'draft'
                && $profile->updated_by === $profile->user_id
                && strlen(trim((string) $profile->update_note)) >= 8
                && count(array_diff($dirty, ['status', 'investor_type', 'legal_name', 'organisation_name', 'country_code', 'contact_phone', 'updated_by', 'update_note', 'updated_at'])) === 0;
            $review = $original === 'in_review' && in_array($profile->status, ['approved', 'rejected'], true)
                && $profile->reviewed_by !== null && $profile->reviewed_by !== $profile->user_id
                && $profile->reviewed_at !== null && strlen(trim((string) $profile->review_note)) >= 8
                && count(array_diff($dirty, ['status', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_at'])) === 0;
            $suspend = $original === 'approved' && $profile->status === 'suspended'
                && $profile->suspended_by !== null && $profile->suspended_by !== $profile->user_id
                && $profile->suspended_at !== null && strlen(trim((string) $profile->suspension_reason)) >= 8
                && count(array_diff($dirty, ['status', 'suspended_by', 'suspended_at', 'suspension_reason', 'updated_at'])) === 0;
            if (! $draftEdit && ! $submit && ! $revise && ! $review && ! $suspend) {
                throw new LogicException('Investor profiles may only change through controlled workflow transitions.');
            }
        });
        static::deleting(function (): void {
            throw new LogicException('Investor profiles are retained for audit and cannot be deleted.');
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
}
