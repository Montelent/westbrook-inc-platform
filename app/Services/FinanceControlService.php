<?php

namespace App\Services;

use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\LedgerPeriod;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class FinanceControlService
{
    public function createAccount(array $input, User $actor, Request $request): LedgerAccount
    {
        $this->authorize($actor, 'finance.accounts.manage');
        $data = validator($input, [
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:ledger_accounts,code'],
            'name' => ['required', 'string', 'max:160'],
            'account_type' => ['required', Rule::in(['asset', 'liability', 'equity', 'income', 'expense'])],
            'normal_balance' => ['required', Rule::in(['debit', 'credit'])],
            'currency_policy' => ['required', Rule::in(['single', 'multi'])],
            'currency_code' => ['nullable', 'required_if:currency_policy,single', 'exists:currencies,code'],
            'parent_id' => ['nullable', 'integer', 'exists:ledger_accounts,id'],
            'is_control' => ['sometimes', 'boolean'],
        ])->validate();
        abort_if($data['currency_policy'] === 'multi' && ($data['currency_code'] ?? null) !== null && $data['currency_code'] !== '', 422, 'Multi-currency accounts cannot specify a fixed currency.');
        if (isset($data['parent_id']) && $data['parent_id'] !== '') {
            $parent = LedgerAccount::findOrFail($data['parent_id']);
            abort_unless($parent->status === 'active' && $parent->account_type === $data['account_type'], 422, 'Parent account must be active and have the same account type.');
        }

        return DB::transaction(function () use ($data, $actor, $request): LedgerAccount {
            $account = LedgerAccount::create([...$data, 'uuid' => (string) Str::uuid(), 'is_control' => (bool) ($data['is_control'] ?? false), 'is_system' => false, 'status' => 'active']);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'finance.account.created', 'Chart-of-accounts account created.', null, [
                'account_id' => $account->id, 'code' => $account->code, 'account_type' => $account->account_type,
            ]);


            return $account;
        });
    }

    public function setAccountStatus(int $accountId, string $status, User $actor, Request $request): LedgerAccount
    {
        $this->authorize($actor, 'finance.accounts.manage');
        abort_unless(in_array($status, ['active', 'inactive'], true), 422);
        return DB::transaction(function () use ($accountId, $status, $actor, $request): LedgerAccount {
            $account = LedgerAccount::query()->lockForUpdate()->findOrFail($accountId);
            abort_if($account->is_system && $status !== 'active', 422, 'System accounts cannot be deactivated through this workflow.');
            abort_if($status === 'inactive' && $account->children()->where('status', 'active')->exists(), 422, 'Deactivate active child accounts before deactivating this parent account.');
            $before = ['status' => $account->status];
            $account->forceFill(['status' => $status])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'finance.account.status_changed', 'Chart-of-accounts status changed.', $before, ['account_id' => $account->id, 'status' => $status]);

            return $account;
        });
    }

    public function createPeriod(array $input, User $actor, Request $request): LedgerPeriod
    {
        $this->authorize($actor, 'finance.periods.manage');
        $data = validator($input, [
            'label' => ['required', 'string', 'max:80', 'unique:ledger_periods,label'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ])->validate();
        return DB::transaction(function () use ($data, $actor, $request): LedgerPeriod {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(20261226, 7)');
            }
            LedgerPeriod::query()->lockForUpdate()->get(['id']);
            $overlap = LedgerPeriod::query()->whereDate('starts_on', '<=', $data['ends_on'])->whereDate('ends_on', '>=', $data['starts_on'])->exists();
            abort_if($overlap, 422, 'Accounting periods cannot overlap.');
            $period = LedgerPeriod::create([...$data, 'uuid' => (string) Str::uuid(), 'status' => 'open', 'opened_by' => $actor->id]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'finance.period.opened', 'Accounting period opened.', null, [
                'period_id' => $period->id, 'label' => $period->label, 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'],
            ]);



            return $period;
        });
    }

    public function closePeriod(int $periodId, User $actor, Request $request): LedgerPeriod
    {
        $this->authorize($actor, 'finance.periods.manage');
        return DB::transaction(function () use ($periodId, $actor, $request): LedgerPeriod {
            $period = LedgerPeriod::query()->lockForUpdate()->findOrFail($periodId);
            abort_unless($period->status === 'open', 409, 'Only open accounting periods can be closed.');
            $unresolved = $period->entries()->where(function ($query): void {
                $query->where('status', 'draft')->orWhere('approval_status', 'pending');
            })->exists();
            abort_if($unresolved, 409, 'Resolve every draft or pending journal approval before closing this period.');
            $period->forceFill(['status' => 'closed', 'closed_by' => $actor->id, 'closed_at' => now()])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'finance.period.closed', 'Accounting period closed.', ['status' => 'open'], ['period_id' => $period->id, 'status' => 'closed']);

            return $period;
        });
    }

    public function submitJournal(string $uuid, User $actor, Request $request): JournalEntry
    {
        $this->authorize($actor, 'finance.ledger.draft');
        return DB::transaction(function () use ($uuid, $actor, $request): JournalEntry {
            $entry = JournalEntry::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($entry->status === 'draft' && $entry->approval_status === 'not_required', 409, 'This journal is not an editable draft awaiting submission.');
            $entry->forceFill(['approval_status' => 'pending', 'submitted_for_approval_at' => now()])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'ledger.journal.submitted', 'Journal submitted for independent approval.', null, ['journal_uuid' => $entry->uuid, 'entry_number' => $entry->entry_number]);



            return $entry;
        });
    }

    public function reviewJournal(string $uuid, string $decision, string $note, User $actor, Request $request): JournalEntry
    {
        $this->authorize($actor, 'finance.ledger.review');
        abort_unless(in_array($decision, ['approve', 'reject'], true), 422);
        return DB::transaction(function () use ($uuid, $decision, $note, $actor, $request): JournalEntry {
            $entry = JournalEntry::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($entry->status === 'draft' && $entry->approval_status === 'pending', 409, 'This journal is not awaiting approval.');
            abort_if($entry->created_by === $actor->id, 403, 'The journal maker cannot approve their own journal.');
            $before = ['approval_status' => $entry->approval_status];
            $entry->forceFill([
                'status' => $decision === 'reject' ? 'void' : 'draft',
                'approval_status' => $decision === 'approve' ? 'approved' : 'rejected',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'approval_note' => $note,
            ])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'ledger.journal.'.$entry->approval_status, $note, $before, [
                'journal_uuid' => $entry->uuid, 'entry_number' => $entry->entry_number, 'maker_id' => $entry->created_by,
            ]);

            return $entry;
        });
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->hasRole('super-admin') || $actor->hasPermissionTo($permission), 403);
    }
}
