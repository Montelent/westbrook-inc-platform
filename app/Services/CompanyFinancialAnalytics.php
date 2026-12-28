<?php

namespace App\\Services;

use Illuminate\\Support\\Facades\\DB;

class CompanyFinancialAnalytics
{
    public function trialBalance(?string $from, ?string $to, ?string $currency): array
    {
        $base = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')
            ->where('journal_entries.status', 'posted')
            ->when($to, fn ($q) => $q->whereDate('journal_entries.effective_date', '<=', $to))
            ->when($currency, fn ($q) => $q->where('journal_lines.currency_code', $currency));

        $opening = (clone $base)
            ->when($from, fn ($q) => $q->whereDate('journal_entries.effective_date', '<', $from))
            ->selectRaw('journal_lines.ledger_account_id, journal_lines.currency_code, SUM(journal_lines.debit) as debit, SUM(journal_lines.credit) as credit')
            ->groupBy('journal_lines.ledger_account_id', 'journal_lines.currency_code');

        $activity = (clone $base)
            ->when($from, fn ($q) => $q->whereDate('journal_entries.effective_date', '>=', $from))
            ->selectRaw('journal_lines.ledger_account_id, journal_lines.currency_code, SUM(journal_lines.debit) as debit, SUM(journal_lines.credit) as credit')
            ->groupBy('journal_lines.ledger_account_id', 'journal_lines.currency_code');

        $rows = DB::query()->fromSub($activity, 'activity')
            ->join('ledger_accounts as accounts', 'accounts.id', '=', 'activity.ledger_account_id')
            ->leftJoinSub($opening, 'opening', function ($join): void {
                $join->on('opening.ledger_account_id', '=', 'activity.ledger_account_id')
                    ->on('opening.currency_code', '=', 'activity.currency_code');
            })
            ->selectRaw('accounts.id as account_id, accounts.code, accounts.name, accounts.account_type, accounts.normal_balance, activity.currency_code, COALESCE(opening.debit, 0) as opening_debit, COALESCE(opening.credit, 0) as opening_credit, activity.debit as period_debit, activity.credit as period_credit')
            ->orderBy('accounts.code')->orderBy('activity.currency_code')->get();

        return $rows->map(function ($row): array {
            $openingNet = (string) bcsub((string) $row->opening_debit, (string) $row->opening_credit, 8);
            $closingNet = (string) bcadd($openingNet, (string) bcsub((string) $row->period_debit, (string) $row->period_credit, 8), 8);

            return [
                'account_id' => (int) $row->account_id, 'code' => $row->code, 'name' => $row->name,
                'account_type' => $row->account_type, 'normal_balance' => $row->normal_balance,
                'currency_code' => $row->currency_code, 'opening_debit' => $row->opening_debit,
                'opening_credit' => $row->opening_credit, 'period_debit' => $row->period_debit,
                'period_credit' => $row->period_credit,
                'closing_debit' => bccomp($closingNet, '0', 8) > 0 ? $closingNet : '0.00000000',
                'closing_credit' => bccomp($closingNet, '0', 8) < 0 ? ltrim($closingNet, '-') : '0.00000000',
            ];
        })->all();
    }

    public function accountActivity(int $accountId, ?string $from, ?string $to, ?string $currency)
    {
        return DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')
            ->where('journal_entries.status', 'posted')
            ->where('journal_lines.ledger_account_id', $accountId)
            ->when($from, fn ($q) => $q->whereDate('journal_entries.effective_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('journal_entries.effective_date', '<=', $to))
            ->when($currency, fn ($q) => $q->where('journal_lines.currency_code', $currency))
            ->select([
                'journal_entries.uuid as journal_uuid', 'journal_entries.entry_number',
                'journal_entries.description as journal_description', 'journal_entries.effective_date',
                'journal_entries.posted_at', 'journal_entries.reversal_of_id',
                'journal_lines.line_number', 'journal_lines.description as line_description',
                'journal_lines.currency_code', 'journal_lines.debit', 'journal_lines.credit',
            ])
            ->orderBy('journal_entries.effective_date')->orderBy('journal_entries.id')
            ->orderBy('journal_lines.line_number')->paginate(50)->withQueryString();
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
            ->orderBy('ledger_accounts.account_type')->orderBy('ledger_accounts.code')->get();
    }
}
