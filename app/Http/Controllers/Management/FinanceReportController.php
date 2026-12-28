<?php

namespace App\\Http\\Controllers\\Management;

use App\\Models\\Currency;
use App\\Models\\LedgerAccount;
use App\\Services\\CompanyFinancialAnalytics;\nuse App\\Services\\GovernanceAudit;\nuse Symfony\\Component\\HttpFoundation\\StreamedResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Routing\\Controller;
use Inertia\\Inertia;
use Inertia\\Response;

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
}
