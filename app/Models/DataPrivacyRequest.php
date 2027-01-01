<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class DataPrivacyRequest extends Model
{
    protected $fillable = ['uuid','subject_user_id','request_type','description','status','reviewed_by','reviewed_at','review_decision','review_note'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Privacy request records are retained for audit.'));
    }

    public function subject(): BelongsTo { return $this->belongsTo(User::class, 'subject_user_id'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function events(): HasMany { return $this->hasMany(DataPrivacyRequestEvent::class, 'privacy_request_id'); }
}
