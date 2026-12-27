<?php

namespace App\Http\Controllers\Management;

use App\Models\CompanyFinancialItem;
use App\Models\CompanyFinancialItemEvidence;
use App\Models\Currency;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\LedgerPeriod;
use App\Services\CompanyFinancialItemService;
use App\Services\FinanceControlService;
use App\Services\GovernanceAudit;
use App\Services\JournalPostingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceControlController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Portals/Finance', [
            'accounts' => LedgerAccount::query()->with('parent:id,code,name')->withCount('lines')->orderBy('code')->get(),
            'periods' => LedgerPeriod::query()->withCount(['entries as draft_entries_count' => fn ($q) => $q->where('status', 'draft')])->orderByDesc('starts_on')->limit(36)->get(),
            'journals' => JournalEntry::query()->with(['creator:id,name', 'poster:id,name', 'lines.account:id,code,name'])->latest()->limit(50)->get(),
            'companyItems' => $request->user()->can('finance.company_items.read') ? CompanyFinancialItem::query()->with(['creator:id,name', 'reviewer:id,name', 'primaryAccount:id,code,name', 'counterAccount:id,code,name', 'journal:id,uuid,status,entry_number', 'revisionOf:id,uuid', 'revision:id,uuid,revision_of_id'])->when($request->user()->can('finance.company_items.evidence.read'), fn ($query) => $query->with('evidence:id,uuid,company_financial_item_id,original_filename,file_size,created_at'))->latest()->limit(100)->get() : collect(),
            'companyItemReport' => $request->user()->can('finance.company_items.read') ? DB::table('company_financial_items')->join('ledger_periods', 'ledger_periods.id', '=', 'company_financial_items.period_id')->selectRaw('company_financial_items.item_type, company_financial_items.currency_code, company_financial_items.period_id, ledger_periods.label as period_label, company_financial_items.status, COUNT(*) as item_count, SUM(company_financial_items.amount) as total_amount')->groupBy('company_financial_items.item_type', 'company_financial_items.currency_code', 'company_financial_items.period_id', 'ledger_periods.label', 'company_financial_items.status')->orderByDesc('company_financial_items.period_id')->orderBy('company_financial_items.currency_code')->orderBy('company_financial_items.item_type')->orderBy('company_financial_items.status')->limit(500)->get() : collect(),
            'currencies' => Currency::query()->where('is_active', true)->orderBy('code')->get(['code', 'name']),
            'currentUserId' => $request->user()->id,
            'abilities' => [
                'manageAccounts' => $request->user()->can('finance.accounts.manage'),
                'managePeriods' => $request->user()->can('finance.periods.manage'),
                'draftJournals' => $request->user()->can('finance.ledger.draft'),
                'reviewJournals' => $request->user()->can('finance.ledger.review'),
                'postJournals' => $request->user()->can('finance.ledger.post'),
                'readCompanyItems' => $request->user()->can('finance.company_items.read'),
                'createCompanyItems' => $request->user()->can('finance.company_items.create'),
                'submitCompanyItems' => $request->user()->can('finance.company_items.submit'),
                'reviewCompanyItems' => $request->user()->can('finance.company_items.approve'),
                'postCompanyItems' => $request->user()->can('finance.company_items.post'),
                'cancelCompanyItems' => $request->user()->can('finance.company_items.cancel'),
                'uploadCompanyEvidence' => $request->user()->can('finance.company_items.evidence.upload'),
                'readCompanyEvidence' => $request->user()->can('finance.company_items.evidence.read'),
            ],
            'summary' => [
                'accounts' => LedgerAccount::where('status', 'active')->count(),
                'open_periods' => LedgerPeriod::where('status', 'open')->count(),
                'pending_approvals' => JournalEntry::where('approval_status', 'pending')->count(),
                'posted_journals' => JournalEntry::where('status', 'posted')->count(),
            ],
        ]);
    }

    public function createAccount(Request $request, FinanceControlService $service): RedirectResponse
    {
        $service->createAccount($request->all(), $request->user(), $request);

        return back()->with('success', 'Ledger account created.');
    }

    public function accountStatus(Request $request, int $account, FinanceControlService $service): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:active,inactive']]);
        $service->setAccountStatus($account, $data['status'], $request->user(), $request);

        return back()->with('success', 'Ledger account status updated.');
    }

    public function createPeriod(Request $request, FinanceControlService $service): RedirectResponse
    {
        $service->createPeriod($request->all(), $request->user(), $request);

        return back()->with('success', 'Accounting period opened.');
    }

    public function closePeriod(Request $request, int $period, FinanceControlService $service): RedirectResponse
    {
        $service->closePeriod($period, $request->user(), $request);

        return back()->with('success', 'Accounting period closed.');
    }

    public function submitJournal(Request $request, string $journal, FinanceControlService $service): RedirectResponse
    {
        $service->submitJournal($journal, $request->user(), $request);

        return back()->with('success', 'Journal submitted for independent approval.');
    }

    public function reviewJournal(Request $request, string $journal, FinanceControlService $service): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'note' => ['required', 'string', 'min:8', 'max:500']]);
        $service->reviewJournal($journal, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Journal approval decision recorded.');
    }

    public function postJournal(Request $request, string $journal, JournalPostingService $service): RedirectResponse
    {
        $service->postDraft($journal, $request->user(), $request);

        return back()->with('success', 'Approved journal posted.');
    }

    public function createCompanyItem(Request $request, CompanyFinancialItemService $service): RedirectResponse
    {
        $service->create($request->all(), $request->user(), $request);

        return back()->with('success', 'Company revenue or expense item created.');
    }

    public function uploadCompanyItemEvidence(Request $request, string $item, CompanyFinancialItemService $service): RedirectResponse
    {
        $data = $request->validate(['evidence' => ['required', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png,webp']]);
        $service->uploadEvidence($item, $data['evidence'], $request->user(), $request);

        return back()->with('success', 'Private evidence uploaded and recorded.');
    }

    public function downloadCompanyItemEvidence(Request $request, string $item, string $evidence): StreamedResponse
    {
        abort_unless($request->user()->can('finance.company_items.evidence.read'), 403);
        $companyItem = CompanyFinancialItem::query()->where('uuid', $item)->firstOrFail();
        $record = CompanyFinancialItemEvidence::query()->where('company_financial_item_id', $companyItem->id)->where('uuid', $evidence)->firstOrFail();
        abort_unless($record->disk === 'local' && Storage::disk('local')->exists($record->storage_path), 404);
        $actualHash = hash_file('sha256', Storage::disk('local')->path($record->storage_path));
        abort_unless(is_string($actualHash) && hash_equals($record->sha256, $actualHash), 409, 'The evidence file failed its integrity check.');

        app(GovernanceAudit::class)->record($request, $request->user()->id, null, 'finance.company_item.evidence_downloaded', 'Private company financial evidence downloaded.', null, [
            'item_uuid' => $companyItem->uuid,
            'evidence_uuid' => $record->uuid,
            'sha256' => $record->sha256,
        ]);

        return Storage::disk('local')->download($record->storage_path, $record->original_filename, [
            'Content-Type' => $record->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function submitCompanyItem(Request $request, string $item, CompanyFinancialItemService $service): RedirectResponse
    {
        $service->submit($item, $request->user(), $request);

        return back()->with('success', 'Company financial item submitted for independent review.');
    }

    public function reviewCompanyItem(Request $request, string $item, CompanyFinancialItemService $service): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'note' => ['required', 'string', 'min:8', 'max:500']]);
        $service->review($item, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Company financial review recorded.');
    }

    public function cancelCompanyItem(Request $request, string $item, CompanyFinancialItemService $service): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:8', 'max:500']]);
        $service->cancel($item, $data['reason'], $request->user(), $request);

        return back()->with('success', 'Company financial item cancelled and retained for audit.');
    }

    public function createCompanyJournal(Request $request, string $item, CompanyFinancialItemService $service, JournalPostingService $journals): RedirectResponse
    {
        $service->createJournal($item, $request->user(), $request, $journals);

        return back()->with('success', 'Ledger draft created. It must pass the separate journal review and posting workflow.');
    }

    public function markCompanyItemPosted(Request $request, string $item, CompanyFinancialItemService $service): RedirectResponse
    {
        $service->markPosted($item, $request->user(), $request);

        return back()->with('success', 'Company financial item marked posted against its posted ledger journal.');
    }
}
