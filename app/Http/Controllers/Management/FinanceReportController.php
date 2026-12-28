<?php

namespace App\Http\Controllers\Management;

use App\Models\Currency;
use App\Models\LedgerAccount;
use App\Models\LedgerPeriod;
use App\Services\CompanyFinancialAnalytics;
use App\Services\GovernanceAudit;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;

class FinanceReportController extends Controller
{
    public function index(Request $request, CompanyFinancialAnalytics $analytics): Response
    {
        abort_unless($request->user()->can('finance.reports.read'), 403);

        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'currency' => ['nullable', 'string', 'size:3', 'exists:currencies,code'],
            'account_id' => ['nullable', 'integer', 'exists:ledger_accounts,id'],
        ]);

        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $currency = $filters['currency'] ?? null;
        $accountId = isset($filters['account_id']) ? (int) $filters['account_id'] : null;

        return Inertia::render('Portals/FinanceReports', [
            'filters' => [...$filters, 'from' => $from, 'to' => $to, 'currency' => $currency, 'account_id' => $accountId],
            'accounts' => LedgerAccount::query()->orderBy('code')->get(['id', 'code', 'name', 'account_type']),
            'periods' => LedgerPeriod::query()->orderByDesc('starts_on')->limit(60)->get(['id', 'label', 'starts_on', 'ends_on', 'status']),
            'currencies' => Currency::query()->where('is_active', true)->orderBy('code')->get(['code', 'name']),
            'trialBalance' => $analytics->trialBalance($from, $to, $currency),
            'incomeExpense' => $analytics->incomeExpenseSummary($from, $to, $currency),
            'balanceSheetSummary' => $analytics->balanceSheetSummary($to, $currency),
            'accountActivity' => $accountId ? $analytics->accountActivity($accountId, $from, $to, $currency) : null,
            'reportBasis' => [
                'source' => 'Posted journal lines only',
                'date_basis' => 'Journal effective date',
                'opening_balance' => 'Posted activity before the selected start date',
                'currency' => $currency ?: 'Separate rows per currency; no conversion',
                'status' => 'Management information only; not audited or statutory financial statements',
            ],
        ]);
    }

    public function export(Request $request, CompanyFinancialAnalytics $analytics, GovernanceAudit $audit): StreamedResponse
    {
        abort_unless($request->user()->can('finance.reports.read'), 403);

        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'currency' => ['nullable', 'string', 'size:3', 'exists:currencies,code'],
        ]);
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $currency = $filters['currency'] ?? null;
        $audit->record($request, $request->user()->id, null, 'finance.report.trial_balance.exported', 'Trial balance CSV exported.', null, [
            'from' => $from, 'to' => $to, 'currency' => $currency, 'source' => 'posted_journal_lines',
        ]);
        $rows = $analytics->trialBalance($from, $to, $currency);

        return response()->streamDownload(function () use ($rows, $from, $to): void {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, ['WESTBROOK INC. - Management Information / Trial Balance']);
            fputcsv($stream, ['Source', 'Posted journal lines only']);
            fputcsv($stream, ['Effective date from', $from ?? 'All available']);
            fputcsv($stream, ['Effective date to', $to ?? 'Current']);
            fputcsv($stream, ['Account code', 'Account name', 'Account type', 'Currency', 'Opening debit', 'Opening credit', 'Period debit', 'Period credit', 'Closing debit', 'Closing credit']);
            $safeText = fn ($value): string => preg_match('/^[=+@-]/', (string) $value) ? "'".$value : (string) $value;
            foreach ($rows as $row) {
                fputcsv($stream, [
                    $safeText($row['code']), $safeText($row['name']), $safeText($row['account_type']), $safeText($row['currency_code']),
                    $row['opening_debit'], $row['opening_credit'], $row['period_debit'], $row['period_credit'],
                    $row['closing_debit'], $row['closing_credit'],
                ]);
            }
            fputcsv($stream, ['Not audited financial statements; no currency conversion applied.']);
            fclose($stream);
        }, 'westbrook-trial-balance.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

}
