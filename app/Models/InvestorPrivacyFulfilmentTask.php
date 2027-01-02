<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvestorPrivacyFulfilmentTask extends Model
{
    protected $fillable=['uuid','fulfilment_case_id','task_type','data_source_reference','assigned_to','due_at','status','completion_note','completed_by','completed_at'];
    protected function casts(): array { return ['due_at'=>'date','completed_at'=>'datetime']; }
    public function case(): BelongsTo { return $this->belongsTo(InvestorPrivacyFulfilmentCase::class,'fulfilment_case_id'); }
    protected static function booted(): void { static::deleting(fn()=>throw new LogicException('Privacy fulfilment tasks are retained for audit.')); }
}
