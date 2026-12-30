<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InvestmentPortfolio extends Model
{
    protected $fillable = [
        'uuid', 'portfolio_code', 'investor_profile_id', 'organisation_account_id', 'name', 'mandate_type',
        'base_currency_code', 'status', 'created_by', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note',
    ];

    public function organisationAccount(): BelongsTo { return $this->belongsTo(InvestorOrganisationAccount::class, 'organisation_account_id'); }

    public function investorProfile(): BelongsTo
    {
        return $this->belongsTo(InvestorProfile::class);
    }

    public function baseCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'base_currency_code', 'code');
    }

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function valuations(): HasMany
    {
        return $this->hasMany(PortfolioValuationRun::class, 'portfolio_id');
    }

    public function positions(): HasMany
    {
        return $this->hasMany(PortfolioPositionSnapshot::class, 'portfolio_id');
    }
}
