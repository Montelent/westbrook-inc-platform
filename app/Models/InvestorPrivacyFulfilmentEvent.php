<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class InvestorPrivacyFulfilmentEvent extends Model
{
    public $timestamps=false;
    protected $fillable=['uuid','fulfilment_case_id','event_type','from_status','to_status','note','actor_id','created_at'];
    protected static function booted(): void { static::updating(fn()=>throw new LogicException('Fulfilment events are immutable.')); static::deleting(fn()=>throw new LogicException('Fulfilment events are immutable.')); }
}
