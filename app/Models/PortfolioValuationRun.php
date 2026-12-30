<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PortfolioValuationRun extends Model
{
    protected $fillable = [
        'uuid', 'portfolio_id', 'valuation_date', 'base_currency_code', 'methodology_code',
        'methodology_version', 'status', 'total_market_value', 'position_count',
        'valued_position_count', 'exception_count', 'created_by', 'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'valuation_date' => 'date',
            'total_market_value' => 'decimal:22',
            'generated_at' => 'datetime',
        ];
    }

    public function portfolio(): BelongsTo
    {
        return $this->belongsTo(InvestmentPortfolio::class, 'portfolio_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function review(): HasOne
    {
        return $this->hasOne(PortfolioValuationReview::class, 'valuation_run_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PortfolioValuationLine::class, 'valuation_run_id');
    }
}
