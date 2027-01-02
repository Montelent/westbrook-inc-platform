<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class InvestorPrivacyRequestAppeal extends Model
{
    protected $fillable=['uuid','privacy_request_id','submitted_by','reason','status','reviewed_by','review_note','reviewed_at'];
    protected function casts(): array { return ['reviewed_at'=>'datetime']; }
    protected static function booted(): void { static::deleting(fn()=>throw new LogicException('Appeal records are retained for audit.')); }
}
