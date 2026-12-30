<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class FinancialInsightDraft extends Model
{
    protected $fillable = [
        'uuid', 'portfolio_id', 'insight_type', 'generation_type', 'provider_code',
        'model_name', 'prompt_version', 'content', 'source_snapshot', 'source_hash',
        'status', 'generated_by', 'generated_at',
    ];

    protected function casts(): array
    {
        return ['source_snapshot' => 'array', 'generated_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $draft): void {
            if ($draft->getDirty() !== [] && array_diff(array_keys($draft->getDirty()), ['status', 'updated_at']) !== []) {
                throw new LogicException('Financial insight content and provenance are immutable.');
            }
        });
        static::deleting(fn () => throw new LogicException('Financial insight drafts are retained for audit.'));
    }

    public function portfolio(): BelongsTo
    {
        return $this->belongsTo(InvestmentPortfolio::class, 'portfolio_id');
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function review(): HasOne
    {
        return $this->hasOne(FinancialInsightReview::class, 'financial_insight_draft_id');
    }
}
