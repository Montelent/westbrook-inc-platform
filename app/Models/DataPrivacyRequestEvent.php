<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class DataPrivacyRequestEvent extends Model
{
    public $timestamps = false;
    protected $fillable = ['uuid','privacy_request_id','actor_id','event_type','from_status','to_status','note','created_at'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Privacy request events are immutable.'));
        static::deleting(fn () => throw new LogicException('Privacy request events are retained for audit.'));
    }

    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'actor_id'); }
}
