<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;

class InvestmentPortfolio extends Model
{
    protected $fillable = [
        'uuid', 'portfolio_code', 'investor_profile_id', 'name', 'mandate_type',
        'base_currency_code', 'status', 'created_by',
    ];

    public function investorProfile(): BelongsTo
    {
        return $this->belongsTo(InvestorProfile::class);
    }

    public function baseCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'base_currency_code', 'code');
    }

    public function positions(): HasMany
    {
        return $this->hasMany(PortfolioPositionSnapshot::class, 'portfolio_id');
    }
}
