<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvestorOrganisationEvidenceDocumentAccessLog extends Model
{
    public $timestamps = false;
    protected $fillable = ['uuid','document_id','actor_id','action','ip_address','user_agent_hash','created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Document access logs are immutable.'));
        static::deleting(fn () => throw new LogicException('Document access logs are retained for audit.'));
    }

    public function document(): BelongsTo { return $this->belongsTo(InvestorOrganisationEvidenceDocument::class, 'document_id'); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'actor_id'); }
}