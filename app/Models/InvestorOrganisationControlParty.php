<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvestorOrganisationControlParty extends Model
{
    protected $fillable = ['uuid','organisation_account_id','party_type','legal_name','identifier_reference','country_code','ownership_percentage','control_basis','effective_from','effective_to','status','supporting_evidence_id','declared_by','reviewed_by','reviewed_at','review_note'];

    protected function casts(): array
    {
        return [
            'legal_name' => 'encrypted',
            'identifier_reference' => 'encrypted',
            'ownership_percentage' => 'decimal:4',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $party): void {
            $dirty = array_keys($party->getDirty());
            $review = $party->getOriginal('status') === 'in_review'
                && in_array($party->status, ['accepted','quarantined','rejected'], true)
                && $party->reviewed_by !== null && $party->reviewed_at !== null
                && strlen(trim((string) $party->review_note)) >= 8
                && count(array_diff($dirty, ['status','reviewed_by','reviewed_at','review_note','updated_at'])) === 0;
            if (! $review) throw new LogicException('Ownership and control declarations require independent review transitions.');
        });
        static::deleting(fn () => throw new LogicException('Ownership and control declarations are retained for audit.'));
    }

    public function organisation(): BelongsTo { return $this->belongsTo(InvestorOrganisationAccount::class, 'organisation_account_id'); }
    public function evidence(): BelongsTo { return $this->belongsTo(InvestorOrganisationEvidence::class, 'supporting_evidence_id'); }
    public function declarant(): BelongsTo { return $this->belongsTo(User::class, 'declared_by'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
}
