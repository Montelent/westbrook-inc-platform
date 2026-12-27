<?php

namespace App\Services;

use App\Models\BankAccount;
use App\Models\JournalLine;
use App\Models\LedgerPeriod;
use App\Models\Reconciliation;
use App\Models\StatementLine;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TreasuryReconciliationService
{
    public function create(array $input, User $actor, Request $request): Reconciliation
    {
        $this->authorize($actor, 'treasury.reconciliation.manage');
        $data = validator($input, [
            'bank_account_id' => ['required', 'integer', 'exists:bank_accounts,id'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ])->validate();

        return DB::transaction(function () use ($data, $actor, $request): Reconciliation {
            $bankAccount = BankAccount::query()->lockForUpdate()->findOrFail($data['bank_account_id']);
            abort_unless($bankAccount->status === 'active', 409, 'Only active treasury accounts can be reconciled.');

            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(20261227, ?)', [$bankAccount->id]);
            }

            $openPeriods = LedgerPeriod::query()
                ->where('status', 'open')
                ->whereDate('starts_on', '<=', $data['start_date'])
                ->whereDate('ends_on', '>=', $data['end_date'])
                ->lockForUpdate()
                ->get(['id']);
            abort_unless($openPeriods->count() === 1, 422, 'The reconciliation range must be fully contained in exactly one open accounting period.');

            $overlap = Reconciliation::query()
                ->where('bank_account_id', $bankAccount->id)
                ->whereDate('start_date', '<=', $data['end_date'])
                ->whereDate('end_date', '>=', $data['start_date'])
                ->exists();
            abort_if($overlap, 409, 'A reconciliation already exists for an overlapping period on this treasury account.');

            $lines = StatementLine::query()
                ->whereNull('reconciliation_id')
                ->whereBetween('transaction_date', [$data['start_date'], $data['end_date']])
                ->whereHas('statementImport', fn ($query) => $query->where('bank_account_id', $bankAccount->id))
                ->lockForUpdate()
                ->limit(5001)
                ->get();
            abort_unless($lines->isNotEmpty(), 422, 'No unassigned statement lines exist in the selected date range.');
            abort_if($lines->count() > 5000, 422, 'A single reconciliation is limited to 5,000 statement lines. Narrow the date range or reconcile in separate non-overlapping periods.');

            $reconciliation = Reconciliation::create([
                'uuid' => (string) Str::uuid(),
                'bank_account_id' => $bankAccount->id,
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'status' => 'draft',
                'prepared_by' => $actor->id,
            ]);

            foreach ($lines as $line) {
                $line->forceFill(['reconciliation_id' => $reconciliation->id])->save();
            }

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'treasury.reconciliation.created', 'Treasury reconciliation created.', null, [
                'reconciliation_id' => $reconciliation->id,
                'bank_account_id' => $bankAccount->id,
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'statement_line_count' => $lines->count(),
            ]);

            return $reconciliation->load('statementLines');
        });
    }

    public function matchLine(string $reconciliationUuid, int $statementLineId, int $journalLineId, User $actor, Request $request): StatementLine
    {
        $this->authorize($actor, 'treasury.reconciliation.manage');

        return DB::transaction(function () use ($reconciliationUuid, $statementLineId, $journalLineId, $actor, $request): StatementLine {
            $reconciliation = Reconciliation::query()->where('uuid', $reconciliationUuid)->lockForUpdate()->firstOrFail();
            abort_unless($reconciliation->status === 'draft', 409, 'Only draft reconciliations can be changed.');
            $line = StatementLine::query()->where('reconciliation_id', $reconciliation->id)->lockForUpdate()->findOrFail($statementLineId);
            abort_unless($line->status === 'unmatched', 409, 'Only unmatched statement lines can be matched.');

            $bankAccount = $reconciliation->bankAccount;
            $journalLine = JournalLine::query()
                ->whereKey($journalLineId)
                ->where('ledger_account_id', $bankAccount->ledger_account_id)
                ->where('currency_code', $line->currency_code)
                ->whereRaw('(debit - credit) = ?', [$line->amount])
                ->whereHas('entry', fn ($query) => $query
                    ->where('status', 'posted')
                    ->whereBetween('effective_date', [$reconciliation->start_date, $reconciliation->end_date]))
                ->lockForUpdate()
                ->first();
            abort_unless($journalLine, 422, 'Selected ledger line must be posted and match the treasury account, date range, currency and exact signed amount.');
            abort_if(
                StatementLine::query()->where('matched_journal_line_id', $journalLine->id)->exists(),
                409,
                'This posted ledger line is already matched to another statement transaction.'
            );

            $line->forceFill([
                'status' => 'matched',
                'matched_journal_line_id' => $journalLine->id,
                'matched_by' => $actor->id,
                'matched_at' => now(),
                'exclusion_reason' => null,
            ])->save();

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'treasury.reconciliation.line_matched', 'Statement transaction matched to a posted ledger line.', null, [
                'reconciliation_id' => $reconciliation->id,
                'statement_line_id' => $line->id,
                'journal_line_id' => $journalLine->id,
                'amount' => $line->amount,
                'currency_code' => $line->currency_code,
            ]);

            return $line->fresh();
        });
    }

    public function excludeLine(string $reconciliationUuid, int $statementLineId, string $reason, User $actor, Request $request): StatementLine
    {
        $this->authorize($actor, 'treasury.reconciliation.manage');
        $data = validator(['reason' => $reason], ['reason' => ['required', 'string', 'min:8', 'max:500']])->validate();

        return DB::transaction(function () use ($reconciliationUuid, $statementLineId, $data, $actor, $request): StatementLine {
            $reconciliation = Reconciliation::query()->where('uuid', $reconciliationUuid)->lockForUpdate()->firstOrFail();
            abort_unless($reconciliation->status === 'draft', 409, 'Only draft reconciliations can be changed.');
            $line = StatementLine::query()->where('reconciliation_id', $reconciliation->id)->lockForUpdate()->findOrFail($statementLineId);
            abort_unless($line->status === 'unmatched', 409, 'Only unmatched statement lines can be excluded.');

            $line->forceFill([
                'status' => 'excluded',
                'matched_by' => $actor->id,
                'matched_at' => now(),
                'exclusion_reason' => $data['reason'],
            ])->save();

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'treasury.reconciliation.line_excluded', 'Statement transaction excluded with a recorded reason.', null, [
                'reconciliation_id' => $reconciliation->id,
                'statement_line_id' => $line->id,
                'reason' => $data['reason'],
            ]);

            return $line->fresh();
        });
    }

    public function unmatchLine(string $reconciliationUuid, int $statementLineId, User $actor, Request $request): StatementLine
    {
        $this->authorize($actor, 'treasury.reconciliation.manage');

        return DB::transaction(function () use ($reconciliationUuid, $statementLineId, $actor, $request): StatementLine {
            $reconciliation = Reconciliation::query()->where('uuid', $reconciliationUuid)->lockForUpdate()->firstOrFail();
            abort_unless($reconciliation->status === 'draft', 409, 'Only draft reconciliations can be changed.');
            $line = StatementLine::query()->where('reconciliation_id', $reconciliation->id)->lockForUpdate()->findOrFail($statementLineId);
            abort_unless($line->status === 'matched', 409, 'Only matched statement lines can be unmatched.');

            $journalLineId = $line->matched_journal_line_id;
            $line->forceFill([
                'status' => 'unmatched',
                'matched_journal_line_id' => null,
                'matched_by' => null,
                'matched_at' => null,
            ])->save();

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'treasury.reconciliation.line_unmatched', 'Statement transaction was unmatched.', null, [
                'reconciliation_id' => $reconciliation->id,
                'statement_line_id' => $line->id,
                'journal_line_id' => $journalLineId,
            ]);

            return $line->fresh();
        });
    }

    public function reincludeLine(string $reconciliationUuid, int $statementLineId, User $actor, Request $request): StatementLine
    {
        $this->authorize($actor, 'treasury.reconciliation.manage');

        return DB::transaction(function () use ($reconciliationUuid, $statementLineId, $actor, $request): StatementLine {
            $reconciliation = Reconciliation::query()->where('uuid', $reconciliationUuid)->lockForUpdate()->firstOrFail();
            abort_unless($reconciliation->status === 'draft', 409, 'Only draft reconciliations can be changed.');
            $line = StatementLine::query()->where('reconciliation_id', $reconciliation->id)->lockForUpdate()->findOrFail($statementLineId);
            abort_unless($line->status === 'excluded', 409, 'Only excluded statement lines can be re-included.');

            $line->forceFill([
                'status' => 'unmatched',
                'matched_by' => null,
                'matched_at' => null,
                'exclusion_reason' => null,
            ])->save();

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'treasury.reconciliation.line_reincluded', 'Previously excluded statement transaction was re-included.', null, [
                'reconciliation_id' => $reconciliation->id,
                'statement_line_id' => $line->id,
            ]);

            return $line->fresh();
        });
    }

    public function submit(string $reconciliationUuid, User $actor, Request $request): Reconciliation
    {
        $this->authorize($actor, 'treasury.reconciliation.manage');

        return DB::transaction(function () use ($reconciliationUuid, $actor, $request): Reconciliation {
            $reconciliation = Reconciliation::query()->where('uuid', $reconciliationUuid)->lockForUpdate()->firstOrFail();
            abort_unless($reconciliation->status === 'draft', 409, 'Only draft reconciliations can be submitted.');
            abort_unless($reconciliation->prepared_by === $actor->id, 403, 'Only the reconciliation preparer can submit it.');
            abort_unless($reconciliation->statementLines()->exists(), 422, 'An empty reconciliation cannot be submitted.');
            abort_if($reconciliation->statementLines()->where('status', 'unmatched')->exists(), 422, 'Resolve every statement line by matching it or recording an exclusion reason.');

            $reconciliation->forceFill(['status' => 'in_review', 'submitted_at' => now(), 'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'treasury.reconciliation.submitted', 'Treasury reconciliation submitted for independent review.', null, [
                'reconciliation_id' => $reconciliation->id,
                'statement_line_count' => $reconciliation->statementLines()->count(),
            ]);

            return $reconciliation->fresh();
        });
    }

    public function review(string $reconciliationUuid, string $decision, string $note, User $actor, Request $request): Reconciliation
    {
        $this->authorize($actor, 'treasury.reconciliation.review');
        $data = validator(['decision' => $decision, 'note' => $note], [
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['required', 'string', 'min:8', 'max:1000'],
        ])->validate();

        return DB::transaction(function () use ($reconciliationUuid, $data, $actor, $request): Reconciliation {
            $reconciliation = Reconciliation::query()->where('uuid', $reconciliationUuid)->lockForUpdate()->firstOrFail();
            abort_unless($reconciliation->status === 'in_review', 409, 'Only submitted reconciliations can be reviewed.');
            abort_unless($reconciliation->prepared_by !== $actor->id, 403, 'The reconciliation preparer cannot approve or reject their own reconciliation.');
            abort_if($reconciliation->statementLines()->where('status', 'unmatched')->exists(), 409, 'Reconciliation lines changed after submission; resolve them before review.');

            $decisionLabel = $data['decision'] === 'approve' ? 'approved' : 'rejected';
            $reconciliation->forceFill([
                'status' => $data['decision'] === 'approve' ? 'approved' : 'draft',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_note' => $data['note'],
            ])->save();

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'treasury.reconciliation.'.$decisionLabel, 'Treasury reconciliation '.$decisionLabel.' after independent review.', null, [
                'reconciliation_id' => $reconciliation->id,
                'prepared_by' => $reconciliation->prepared_by,
                'decision' => $data['decision'],
                'note' => $data['note'],
            ]);

            return $reconciliation->fresh();
        });
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->hasRole('super-admin') || $actor->hasPermissionTo($permission), 403);
    }
}
