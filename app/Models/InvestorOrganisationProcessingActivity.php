<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvestorOrganisationProcessingActivity extends Model
{
    protected $fillable = ['uuid','organisation_account_id','activity_name','purpose_description','lawful_basis_reference','data_categories','data_subject_categories','classification','retention_reference','recipient_categories','international_transfer_reference','status','created_by','reviewed_by','reviewed_at','review_note'];

    protected function casts(): array { return ['reviewed_at'=>'datetime']; }

    protected static function booted(): void
    {
        static::updating(function (self $item): void {
            $dirty=array_keys($item->getDirty());
            if ($item->getOriginal('status') !== 'draft' || ! in_array($item->status,['submitted'],true)
                || count(array_diff($dirty,['status','updated_at']))>0) {
                throw new LogicException('Submitted processing activities are immutable pending independent review.');
            }
        });
        static::deleting(fn()=>throw new LogicException('Processing activity records are retained for audit.'));
    }

    public function organisation(): BelongsTo { return $this->belongsTo(InvestorOrganisationAccount::class,'organisation_account_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class,'created_by'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class,'reviewed_by'); }
}
