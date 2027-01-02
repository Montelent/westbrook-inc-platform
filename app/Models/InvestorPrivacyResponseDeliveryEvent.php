<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class InvestorPrivacyResponseDeliveryEvent extends Model
{
    public $timestamps = false;
    protected $fillable = ['uuid','delivery_id','event_type','from_status','to_status','note','actor_id','created_at'];
    protected static function booted(): void
    {
        static::updating(fn()=>throw new LogicException('Privacy delivery events are immutable.'));
        static::deleting(fn()=>throw new LogicException('Privacy delivery events are immutable.'));
    }
}
