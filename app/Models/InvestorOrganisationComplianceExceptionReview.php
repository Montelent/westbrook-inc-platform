<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use LogicException;
class InvestorOrganisationComplianceExceptionReview extends Model {
 protected $fillable=['uuid','exception_id','decision','note','reviewed_by','reviewed_at'];
 protected function casts():array{return ['reviewed_at'=>'datetime'];}
 protected static function booted():void{static::updating(fn()=>throw new LogicException('Exception review history is immutable.'));static::deleting(fn()=>throw new LogicException('Exception review history is retained for audit.'));}
}