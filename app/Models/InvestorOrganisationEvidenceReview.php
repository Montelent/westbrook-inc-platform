<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvestorOrganisationEvidenceReview extends Model
{
    protected $fillable = ['uuid', 'organisation_evidence_id', 'decision', 'note', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Evidence review records are immutable.'));
        static::deleting(fn () => throw new LogicException('Evidence review records are retained for audit.'));
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(InvestorOrganisationEvidence::class, 'organisation_evidence_id');
    }
}
