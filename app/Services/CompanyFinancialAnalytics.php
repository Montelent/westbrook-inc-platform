<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class CompanyFinancialAnalytics
{
    public function trialBalance(?string $from, ?string $to, ?string $currency): array
    {
        $openingDebit = $from
            ? 'CASE WHEN SUM(CASE WHEN journal_entries.effective_date < ? THEN journal_lines.debit - journal_lines.credit ELSE 0 END) > 0 THEN SUM(CASE WHEN journal_entries.effective_date < ? THEN journal_lines.debit - journal_lines.credit ELSE 0 END) ELSE 0 END'
            : '0';
        $openingCredit = $from
            ? 'CASE WHEN SUM(CASE WHEN journal_entries.effective_date < ? THEN journal_lines.credit - journal_lines.debit ELSE 0 END) > 0 THEN SUM(CASE WHEN journal_entries.effective_date < ? THEN journal_lines.credit - journal_lines.debit ELSE 0 END) ELSE 0 END'
            : '0';
        $periodDebit = $from
            ? 'SUM(CASE WHEN journal_entries.effective_date >= ? THEN journal_lines.debit ELSE 0 END)'
            : 'SUM(journal_lines.debit)';
        $periodCredit = $from
            ? 'SUM(CASE WHEN journal_entries.effective_date >= ? THEN journal_lines.credit ELSE 0 END)'
            : 'SUM(journal_lines.credit)';
        $bindings = $from ? [$from, $from, $from, $from, $from, $from] : [];

        $rows = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')
            ->where('journal_entries.status', 'posted')
            ->when($to, fn ($q) => $q->whereDate('journal_entries.effective_date', '<=', $to))
            ->when($currency, fn ($q) => $q->where('journal_lines.currency_code', $currency))
            ->selectRaw(
                'ledger_accounts.id as account_id, ledger_accounts.code, ledger_accounts.name, ledger_accounts.account_type, ledger_accounts.normal_balance, journal_lines.currency_code, ' .
                $openingDebit . ' as opening_debit, ' .
                $openingCredit . ' as opening_credit, ' .
                $periodDebit . ' as period_debit, ' .
                $periodCredit . ' as period_credit, ' .
                'CASE WHEN (SUM(journal_lines.debit) - SUM(journal_lines.credit)) > 0 THEN (SUM(journal_lines.debit) - SUM(journal_lines.credit)) ELSE 0 END as closing_debit, ' .
                'CASE WHEN (SUM(journal_lines.credit) - SUM(journal_lines.debit)) > 0 THEN (SUM(journal_lines.credit) - SUM(journal_lines.debit)) ELSE 0 END as closing_credit',
                $bindings
            )
            ->groupBy('ledger_accounts.id', 'ledger_accounts.code', 'ledger_accounts.name', 'ledger_accounts.account_type', 'ledger_accounts.normal_balance', 'journal_lines.currency_code')
            ->orderBy('ledger_accounts.code')
            ->orderBy('journal_lines.currency_code')
            ->get();

        return $rows->map(fn ($row): array => [
            'account_id' => (int) $row->account_id,
            'code' => $row->code,
            'name' => $row->name,
            'account_type' => $row->account_type,
            'normal_balance' => $row->normal_balance,
            'currency_code' => $row->currency_code,
            'opening_debit' => $row->opening_debit,
            'opening_credit' => $row->opening_credit,
            'period_debit' => $row->period_debit,
            'period_credit' => $row->period_credit,
            'closing_debit' => $row->closing_debit,
            'closing_credit' => $row->closing_credit,
        ])->all();
    }

    public function accountActivity(int $accountId, ?string $from, ?string $to, ?string $currency)
    {
        return DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.status', 'posted')
            ->where('journal_lines.ledger_account_id', $accountId)
            ->when($from, fn ($q) => $q->whereDate('journal_entries.effective_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('journal_entries.effective_date', '<=', $to))
            ->when($currency, fn ($q) => $q->where('journal_lines.currency_code', $currency))
            ->select([
                'journal_entries.uuid as journal_uuid',
                'journal_entries.entry_number',
                'journal_entries.description as journal_description',
                'journal_entries.effective_date',
                'journal_entries.posted_at',
                'journal_entries.reversal_of_id',
                'journal_lines.line_number',
                'journal_lines.description as line_description',
                'journal_lines.currency_code',
                'journal_lines.debit',
                'journal_lines.credit',
            ])
            ->orderBy('journal_entries.effective_date')
            ->orderBy('journal_entries.id')
            ->orderBy('journal_lines.line_number')
            ->paginate(50)
            ->withQueryString();
    }

    public function incomeExpenseSummary(?string $from, ?string $to, ?string $currency)
    {
        return DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')
            ->where('journal_entries.status', 'posted')
            ->whereIn('ledger_accounts.account_type', ['income', 'expense'])
            ->when($from, fn ($q) => $q->whereDate('journal_entries.effective_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('journal_entries.effective_date', '<=', $to))
            ->when($currency, fn ($q) => $q->where('journal_lines.currency_code', $currency))
            ->selectRaw('ledger_accounts.id as account_id, ledger_accounts.code, ledger_accounts.name, ledger_accounts.account_type, journal_lines.currency_code, SUM(journal_lines.debit) as debit_total, SUM(journal_lines.credit) as credit_total')
            ->groupBy('ledger_accounts.id', 'ledger_accounts.code', 'ledger_accounts.name', 'ledger_accounts.account_type', 'journal_lines.currency_code')
            ->orderBy('ledger_accounts.account_type')
            ->orderBy('ledger_accounts.code')
            ->get();
    }

    public function balanceSheetSummary(?string $asOf, ?string $currency)
    {
        return DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')
            ->where('journal_entries.status', 'posted')
            ->whereIn('ledger_accounts.account_type', ['asset', 'liability', 'equity'])
            ->when($asOf, fn ($q) => $q->whereDate('journal_entries.effective_date', '<=', $asOf))
            ->when($currency, fn ($q) => $q->where('journal_lines.currency_code', $currency))
            ->selectRaw('ledger_accounts.account_type, journal_lines.currency_code, CASE WHEN (SUM(journal_lines.debit) - SUM(journal_lines.credit)) > 0 THEN (SUM(journal_lines.debit) - SUM(journal_lines.credit)) ELSE 0 END as closing_debit, CASE WHEN (SUM(journal_lines.credit) - SUM(journal_lines.debit)) > 0 THEN (SUM(journal_lines.credit) - SUM(journal_lines.debit)) ELSE 0 END as closing_credit')
            ->groupBy('ledger_accounts.account_type', 'journal_lines.currency_code')
            ->orderBy('ledger_accounts.account_type')
            ->orderBy('journal_lines.currency_code')
            ->get();
    }
}
