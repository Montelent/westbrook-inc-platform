<?php

namespace App\Http\Controllers\Management;

use App\Models\BankAccount;
use App\Models\Currency;
use App\Models\LedgerAccount;
use App\Models\StatementImport;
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
        return Inertia::render('Portals/Treasury', [
            'bankAccounts' => BankAccount::query()->with('ledgerAccount:id,code,name')->withCount('imports')->orderBy('name')->get(),
            'imports' => StatementImport::query()->with(['bankAccount:id,name,masked_reference,currency_code', 'importer:id,name'])->withCount('lines')->latest('imported_at')->limit(30)->get(),
            'currencies' => Currency::query()->where('is_active', true)->orderBy('code')->get(['code', 'name']),
            'ledgerAccounts' => LedgerAccount::query()->where('status', 'active')->where('is_control', false)->where('account_type', 'asset')->where('currency_policy', 'single')->orderBy('code')->get(['id', 'code', 'name', 'currency_code']),
            'abilities' => [
                'manageAccounts' => $request->user()->can('treasury.accounts.manage'),
                'importStatements' => $request->user()->can('treasury.statements.import'),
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
}
