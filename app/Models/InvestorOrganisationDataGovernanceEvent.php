<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvestorOrganisationDataGovernanceEvent extends Model
{
    public $timestamps=false;
    protected $fillable=['uuid','organisation_account_id','subject_type','subject_id','event_type','from_status','to_status','note','actor_id','created_at'];

    protected static function booted(): void
    {
        static::updating(fn()=>throw new LogicException('Data governance events are immutable.'));
        static::deleting(fn()=>throw new LogicException('Data governance events are retained for audit.'));
    }

    public function organisation(): BelongsTo { return $this->belongsTo(InvestorOrganisationAccount::class,'organisation_account_id'); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class,'actor_id'); }
}
