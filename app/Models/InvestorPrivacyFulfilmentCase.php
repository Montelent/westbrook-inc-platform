<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class InvestorPrivacyFulfilmentCase extends Model
{
    protected $fillable = ['uuid','privacy_request_id','assigned_to','identity_status','identity_evidence_reference','identity_reviewed_by','identity_reviewed_at','response_due_at','fulfilment_status','completed_at'];
    protected function casts(): array { return ['identity_reviewed_at'=>'datetime','response_due_at'=>'date','completed_at'=>'datetime']; }
    protected static function booted(): void { static::deleting(fn()=>throw new LogicException('Privacy fulfilment records are retained for audit.')); }
    public function privacyRequest(): BelongsTo { return $this->belongsTo(InvestorOrganisationPrivacyRequest::class,'privacy_request_id'); }
    public function tasks(): HasMany { return $this->hasMany(InvestorPrivacyFulfilmentTask::class,'fulfilment_case_id'); }
    public function disclosures(): HasMany { return $this->hasMany(InvestorPrivacyDisclosure::class,'fulfilment_case_id'); }
    public function events(): HasMany { return $this->hasMany(InvestorPrivacyFulfilmentEvent::class,'fulfilment_case_id'); }
    public function responseDelivery(): HasOne { return $this->hasOne(InvestorPrivacyResponseDelivery::class,'fulfilment_case_id'); }
}
