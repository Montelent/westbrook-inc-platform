<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;
class InvestorOrganisationComplianceException extends Model {
 protected $fillable=['uuid','obligation_id','organisation_account_id','exception_type','severity','status','summary','assigned_to','opened_by','resolved_by','resolved_at','resolution_note'];
 protected function casts():array{return ['resolved_at'=>'datetime'];}
 protected static function booted():void{
  static::updating(function(self $r):void{$dirty=array_keys($r->getDirty());$valid=in_array($r->getOriginal('status'),['open','in_review'],true)&&in_array($r->status,['in_review','resolved','accepted'],true)&&$r->resolved_by!==null&&$r->resolved_at!==null&&strlen(trim((string)$r->resolution_note))>=8&&count(array_diff($dirty,['status','resolved_by','resolved_at','resolution_note','updated_at']))===0;if(!$valid)throw new LogicException('Compliance exceptions are immutable except for independent resolution.');});
  static::deleting(fn()=>throw new LogicException('Compliance exceptions are retained for audit.'));
 }
 public function obligation():BelongsTo{return $this->belongsTo(InvestorOrganisationObligation::class,'obligation_id');}
 public function organisation():BelongsTo{return $this->belongsTo(InvestorOrganisationAccount::class,'organisation_account_id');}
 public function assignee():BelongsTo{return $this->belongsTo(User::class,'assigned_to');}
 public function reviews():HasMany{return $this->hasMany(InvestorOrganisationComplianceExceptionReview::class,'exception_id');}
}