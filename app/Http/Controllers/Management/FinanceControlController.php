<?php

namespace App\Http\Controllers\Management;

use App\Models\Currency;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\LedgerPeriod;
use App\Services\FinanceControlService;
use App\Services\JournalPostingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;

class FinanceControlController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Portals/Finance', [
            'accounts' => LedgerAccount::query()->with('parent:id,code,name')->withCount('lines')->orderBy('code')->get(),
            'periods' => LedgerPeriod::query()->withCount(['entries as draft_entries_count' => fn ($q) => $q->where('status', 'draft')])->orderByDesc('starts_on')->limit(36)->get(),
            'journals' => JournalEntry::query()->with(['creator:id,name', 'poster:id,name', 'lines.account:id,code,name'])->latest()->limit(50)->get(),
            'currencies' => Currency::query()->where('is_active', true)->orderBy('code')->get(['code', 'name']),
            'currentUserId' => $request->user()->id,
            'abilities' => [
                'manageAccounts' => $request->user()->can('finance.accounts.manage'),
                'managePeriods' => $request->user()->can('finance.periods.manage'),
                'draftJournals' => $request->user()->can('finance.ledger.draft'),
                'reviewJournals' => $request->user()->can('finance.ledger.review'),
                'postJournals' => $request->user()->can('finance.ledger.post'),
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
}
