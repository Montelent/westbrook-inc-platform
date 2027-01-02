<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvestorPrivacyDisclosure extends Model
{
    protected $fillable=['uuid','fulfilment_case_id','artifact_reference','redaction_status','redaction_evidence_reference','disclosure_method','note','status','approved_by','approved_at'];
    protected function casts(): array { return ['approved_at'=>'datetime']; }
    public function case(): BelongsTo { return $this->belongsTo(InvestorPrivacyFulfilmentCase::class,'fulfilment_case_id'); }
    protected static function booted(): void { static::deleting(fn()=>throw new LogicException('Disclosure approval records are retained for audit.')); }
}
