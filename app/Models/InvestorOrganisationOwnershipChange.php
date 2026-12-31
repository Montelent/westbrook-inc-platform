<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvestorOrganisationOwnershipChange extends Model
{
    protected $fillable = ['uuid','organisation_account_id','change_type','change_summary','reason','current_control_party_id','proposed_control_party_id','supporting_evidence_id','proposed_effective_date','status','submitted_by','reviewed_by','reviewed_at','review_note'];

    protected function casts(): array
    {
        return ['proposed_effective_date' => 'date', 'reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $change): void {
            $dirty = array_keys($change->getDirty());
            $valid = $change->getOriginal('status') === 'in_review'
                && in_array($change->status, ['accepted','quarantined','rejected'], true)
                && $change->reviewed_by !== null && $change->reviewed_at !== null
                && strlen(trim((string) $change->review_note)) >= 8
                && count(array_diff($dirty, ['status','reviewed_by','reviewed_at','review_note','updated_at'])) === 0;
            if (! $valid) throw new LogicException('Ownership change requests are immutable except for independent review.');
        });
        static::deleting(fn () => throw new LogicException('Ownership change history is retained for audit.'));
    }

    public function organisation(): BelongsTo { return $this->belongsTo(InvestorOrganisationAccount::class, 'organisation_account_id'); }
    public function currentParty(): BelongsTo { return $this->belongsTo(InvestorOrganisationControlParty::class, 'current_control_party_id'); }
    public function proposedParty(): BelongsTo { return $this->belongsTo(InvestorOrganisationControlParty::class, 'proposed_control_party_id'); }
    public function evidence(): BelongsTo { return $this->belongsTo(InvestorOrganisationEvidence::class, 'supporting_evidence_id'); }
    public function submitter(): BelongsTo { return $this->belongsTo(User::class, 'submitted_by'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
}
