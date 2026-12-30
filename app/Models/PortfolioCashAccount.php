<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PortfolioCashAccount extends Model
{
    protected $fillable = [
        'uuid', 'portfolio_id', 'currency_code', 'custodian_name',
        'account_reference_masked', 'account_type', 'status', 'created_by',
    ];

    public function portfolio(): BelongsTo
    {
        return $this->belongsTo(InvestmentPortfolio::class, 'portfolio_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(PortfolioCashBalanceSnapshot::class, 'cash_account_id');
    }
}
