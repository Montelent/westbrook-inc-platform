<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class InvestorPrivacyResponseDelivery extends Model
{
    protected $fillable = ['uuid','fulfilment_case_id','disclosure_id','delivery_method','recipient_reference','dispatch_reference','dispatched_by','dispatched_at','status','confirmation_reference','confirmed_by','confirmed_at','confirmation_note'];
    protected function casts(): array { return ['dispatched_at'=>'datetime','confirmed_at'=>'datetime']; }
    public function fulfilmentCase(): BelongsTo { return $this->belongsTo(InvestorPrivacyFulfilmentCase::class,'fulfilment_case_id'); }
    public function disclosure(): BelongsTo { return $this->belongsTo(InvestorPrivacyDisclosure::class,'disclosure_id'); }
    public function events(): HasMany { return $this->hasMany(InvestorPrivacyResponseDeliveryEvent::class,'delivery_id'); }
    protected static function booted(): void { static::deleting(fn()=>throw new LogicException('Privacy delivery records are retained for audit.')); }
}
