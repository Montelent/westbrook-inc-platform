<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class InvestorOrganisationPrivacyRequest extends Model
{
    protected $fillable = ['uuid','organisation_account_id','requested_by','request_type','description','status','reviewed_by','reviewed_at','review_note'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $request): void {
            $dirty = array_keys($request->getDirty());
            if ($request->getOriginal('status') !== 'submitted' || ! in_array($request->status, ['accepted','rejected','information_required'], true)
                || $request->reviewed_by === null || $request->reviewed_at === null
                || strlen(trim((string) $request->review_note)) < 8
                || count(array_diff($dirty, ['status','reviewed_by','reviewed_at','review_note','updated_at'])) > 0) {
                throw new LogicException('Privacy requests require a controlled independent review.');
            }
        });
        static::deleting(fn () => throw new LogicException('Privacy requests are retained for audit.'));
    }

    public function organisation(): BelongsTo { return $this->belongsTo(InvestorOrganisationAccount::class, 'organisation_account_id'); }
    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requested_by'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function events(): HasMany { return $this->hasMany(InvestorOrganisationPrivacyRequestEvent::class, 'privacy_request_id'); }
    public function fulfilmentCase(): HasOne { return $this->hasOne(InvestorPrivacyFulfilmentCase::class, 'privacy_request_id'); }
    public function appeals(): HasMany { return $this->hasMany(InvestorPrivacyRequestAppeal::class, 'privacy_request_id'); }
}
