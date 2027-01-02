<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvestorOrganisationConsentRecord extends Model
{
    protected $fillable = ['uuid','organisation_account_id','processing_activity_id','consent_subject_reference','purpose_reference','notice_version','consent_status','captured_at','withdrawn_at','capture_method','evidence_reference','recorded_by'];

    protected function casts(): array { return ['captured_at'=>'datetime','withdrawn_at'=>'datetime']; }

    protected static function booted(): void
    {
        static::updating(function (self $item): void {
            $dirty=array_keys($item->getDirty());
            if ($item->getOriginal('consent_status') !== 'granted' || $item->consent_status !== 'withdrawn'
                || $item->withdrawn_at === null || count(array_diff($dirty,['consent_status','withdrawn_at','updated_at']))>0) {
                throw new LogicException('Consent records permit only an append-preserving withdrawal transition.');
            }
        });
        static::deleting(fn()=>throw new LogicException('Consent records are retained for audit.'));
    }

    public function organisation(): BelongsTo { return $this->belongsTo(InvestorOrganisationAccount::class,'organisation_account_id'); }
    public function activity(): BelongsTo { return $this->belongsTo(InvestorOrganisationProcessingActivity::class,'processing_activity_id'); }
    public function recorder(): BelongsTo { return $this->belongsTo(User::class,'recorded_by'); }
}
