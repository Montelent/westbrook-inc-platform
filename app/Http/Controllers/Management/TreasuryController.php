<?php

namespace App\Http\Controllers\Management;

use App\Models\BankAccount;
use App\Models\Currency;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\Reconciliation;
use App\Models\StatementImport;
use App\Services\TreasuryReconciliationService;
use App\Services\TreasuryStatementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;

class TreasuryController extends Controller
{
    public function index(Request $request): Response
    {
        $bankAccounts = BankAccount::query()->with('ledgerAccount:id,code,name')->withCount('imports')->orderBy('name')->get();

        return Inertia::render('Portals/Treasury', [
            'bankAccounts' => $bankAccounts,
            'imports' => StatementImport::query()->with(['bankAccount:id,name,masked_reference,currency_code', 'importer:id,name'])->withCount('lines')->latest('imported_at')->limit(30)->get(),
            'reconciliations' => Reconciliation::query()
                ->with([
                    'bankAccount:id,name,masked_reference,currency_code,ledger_account_id',
                    'preparer:id,name',
                    'reviewer:id,name',
                    'statementLines' => fn ($query) => $query->with('matchedJournalLine.entry:id,entry_number,description,effective_date,source_reference')->orderBy('transaction_date')->limit(200),
                ])
                ->withCount([
                    'statementLines',
                    'statementLines as matched_lines_count' => fn ($query) => $query->where('status', 'matched'),
                    'statementLines as excluded_lines_count' => fn ($query) => $query->where('status', 'excluded'),
                    'statementLines as unmatched_lines_count' => fn ($query) => $query->where('status', 'unmatched'),
                ])
                ->latest()
                ->limit(10)
                ->get(),
            'journalCandidates' => JournalLine::query()
                ->whereIn('ledger_account_id', $bankAccounts->pluck('ledger_account_id'))
                ->whereHas('entry', fn ($query) => $query->where('status', 'posted'))
                ->with(['account:id,code,name', 'entry:id,entry_number,description,effective_date,source_reference'])
                ->latest('id')
                ->limit(300)
                ->get(['id', 'journal_entry_id', 'ledger_account_id', 'currency_code', 'debit', 'credit']),
            'currencies' => Currency::query()->where('is_active', true)->orderBy('code')->get(['code', 'name']),
            'ledgerAccounts' => LedgerAccount::query()->where('status', 'active')->where('is_control', false)->where('account_type', 'asset')->where('currency_policy', 'single')->orderBy('code')->get(['id', 'code', 'name', 'currency_code']),
            'currentUserId' => $request->user()->id,
            'abilities' => [
                'manageAccounts' => $request->user()->can('treasury.accounts.manage'),
                'importStatements' => $request->user()->can('treasury.statements.import'),
                'manageReconciliations' => $request->user()->can('treasury.reconciliation.manage'),
                'reviewReconciliations' => $request->user()->can('treasury.reconciliation.review'),
            ],
        ]);
    }

    public function createBankAccount(Request $request, TreasuryStatementService $service): RedirectResponse
    {
        $service->createBankAccount($request->all(), $request->user(), $request);

        return back()->with('success', 'Treasury bank account registered.');
    }

    public function importStatement(Request $request, int $bankAccount, TreasuryStatementService $service): RedirectResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
        ]);
        $account = BankAccount::query()->findOrFail($bankAccount);
        $service->importCsv($account, $data['file'], $data['period_start'], $data['period_end'], $request->user(), $request);

        return back()->with('success', 'Statement imported. Duplicate file uploads are idempotent.');
    }

    public function createReconciliation(Request $request, TreasuryReconciliationService $service): RedirectResponse
    {
        $service->create($request->all(), $request->user(), $request);

        return back()->with('success', 'Reconciliation created from unassigned statement lines.');
    }

    public function matchLine(Request $request, string $reconciliation, int $line, TreasuryReconciliationService $service): RedirectResponse
    {
        $data = $request->validate(['journal_line_id' => ['required', 'integer', 'exists:journal_lines,id']]);
        $service->matchLine($reconciliation, $line, $data['journal_line_id'], $request->user(), $request);

        return back()->with('success', 'Statement transaction matched to a posted ledger line.');
    }

    public function excludeLine(Request $request, string $reconciliation, int $line, TreasuryReconciliationService $service): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:8', 'max:500']]);
        $service->excludeLine($reconciliation, $line, $data['reason'], $request->user(), $request);

        return back()->with('success', 'Statement transaction excluded with an audit reason.');
    }

    public function unmatchLine(Request $request, string $reconciliation, int $line, TreasuryReconciliationService $service): RedirectResponse
    {
        $service->unmatchLine($reconciliation, $line, $request->user(), $request);

        return back()->with('success', 'Statement transaction unmatched.');
    }

    public function reincludeLine(Request $request, string $reconciliation, int $line, TreasuryReconciliationService $service): RedirectResponse
    {
        $service->reincludeLine($reconciliation, $line, $request->user(), $request);

        return back()->with('success', 'Excluded statement transaction re-included.');
    }

    public function submitReconciliation(Request $request, string $reconciliation, TreasuryReconciliationService $service): RedirectResponse
    {
        $service->submit($reconciliation, $request->user(), $request);

        return back()->with('success', 'Reconciliation submitted for independent review.');
    }

    public function reviewReconciliation(Request $request, string $reconciliation, TreasuryReconciliationService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        $service->review($reconciliation, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Reconciliation review decision recorded.');
    }
}
