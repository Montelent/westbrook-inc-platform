<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class TradePostSettlementReconciliation extends Model
{
    protected $fillable = [
        'uuid', 'execution_fill_report_id', 'settlement_report_id', 'statement_match_id',
        'portfolio_id', 'cash_account_id', 'position_snapshot_id', 'cash_balance_snapshot_id',
        'source_reference', 'recorded_by',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Post-settlement reconciliations are immutable.'));
        static::deleting(fn () => throw new LogicException('Post-settlement reconciliations are retained for audit.'));
    }

    public function fill(): BelongsTo
    {
        return $this->belongsTo(TradeExecutionFillReport::class, 'execution_fill_report_id');
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(TradeExecutionSettlementReport::class, 'settlement_report_id');
    }

    public function statementMatch(): BelongsTo
    {
        return $this->belongsTo(TradeExecutionStatementMatch::class, 'statement_match_id');
    }

    public function portfolio(): BelongsTo
    {
        return $this->belongsTo(InvestmentPortfolio::class, 'portfolio_id');
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(PortfolioCashAccount::class, 'cash_account_id');
    }

    public function positionSnapshot(): BelongsTo
    {
        return $this->belongsTo(PortfolioPositionSnapshot::class, 'position_snapshot_id');
    }

    public function cashBalanceSnapshot(): BelongsTo
    {
        return $this->belongsTo(PortfolioCashBalanceSnapshot::class, 'cash_balance_snapshot_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function review(): HasOne
    {
        return $this->hasOne(TradePostSettlementReconciliationReview::class, 'post_settlement_reconciliation_id');
    }
}
