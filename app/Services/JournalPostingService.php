<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\LedgerPeriod;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class JournalPostingService
{
    public function createDraft(array $input, User $actor, Request $request): JournalEntry
    {
        $this->authorize($actor, 'finance.ledger.draft');

        $data = Validator::make($input, [
            'description' => ['required', 'string', 'min:3', 'max:500'],
            'effective_date' => ['required', 'date_format:Y-m-d'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
            'source_type' => ['nullable', 'string', 'max:80'],
            'source_reference' => ['nullable', 'string', 'max:120'],
            'lines' => ['required', 'array', 'min:2', 'max:100'],
            'lines.*.ledger_account_id' => ['required', 'integer', 'exists:ledger_accounts,id'],
            'lines.*.currency_code' => ['required', 'string', 'size:3', 'exists:currencies,code'],
            'lines.*.debit' => ['required', 'decimal:0,8'],
            'lines.*.credit' => ['required', 'decimal:0,8'],
            'lines.*.description' => ['nullable', 'string', 'max:240'],
        ])->validate();

        foreach ($data['lines'] as $line) {
            abort_unless($this->isValidAmount($line['debit']) && $this->isValidAmount($line['credit']), 422, 'Journal amounts must be non-negative decimals with at most eight fractional digits.');
            $debitIsZero = $this->isZero($line['debit']);
            $creditIsZero = $this->isZero($line['credit']);
            abort_if($debitIsZero === $creditIsZero, 422, 'Each journal line must contain either a positive debit or a positive credit, but not both.');
        }

        $payloadHash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($data, $actor, $request, $payloadHash): JournalEntry {
            $existing = JournalEntry::where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                abort_unless(hash_equals($existing->payload_hash, $payloadHash), 409, 'The idempotency key was already used with a different journal payload.');

                return $existing;
            }

            $periods = LedgerPeriod::query()
                ->where('status', 'open')
                ->whereDate('starts_on', '<=', $data['effective_date'])
                ->whereDate('ends_on', '>=', $data['effective_date'])
                ->lockForUpdate()
                ->get();
            abort_unless($periods->count() === 1, 422, 'The effective date must belong to exactly one open accounting period.');
            $period = $periods->first();

            $accountIds = collect($data['lines'])->pluck('ledger_account_id')->unique()->values();
            $accounts = LedgerAccount::query()->whereIn('id', $accountIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($accounts->count() === $accountIds->count(), 422, 'One or more ledger accounts are unavailable.');

            $currencyCodes = collect($data['lines'])->pluck('currency_code')->unique()->values();
            $currencies = Currency::query()->whereIn('code', $currencyCodes)->get()->keyBy('code');

            foreach ($data['lines'] as $line) {
                $account = $accounts->get($line['ledger_account_id']);
                $currency = $currencies->get($line['currency_code']);
                abort_unless($account && $account->status === 'active' && ! $account->is_control, 422, 'Journal lines must use active, non-control ledger accounts.');
                abort_unless(in_array($account->currency_policy, ['single', 'multi'], true), 422, 'The ledger account has an invalid currency policy.');
                abort_unless($currency && $currency->is_active, 422, 'Journal lines must use active currencies.');
                if ($account->currency_policy === 'single') {
                    abort_unless($account->currency_code === $line['currency_code'], 422, 'The journal line currency does not match its single-currency ledger account.');
                }
            }

            $entry = JournalEntry::create([
                'uuid' => (string) Str::uuid(),
                'entry_number' => 'JRN-'.Str::upper((string) Str::ulid()),
                'description' => $data['description'],
                'effective_date' => $data['effective_date'],
                'period_id' => $period->id,
                'status' => 'draft',
                'idempotency_key' => $data['idempotency_key'],
                'payload_hash' => $payloadHash,
                'source_type' => $data['source_type'] ?? null,
                'source_reference' => $data['source_reference'] ?? null,
                'created_by' => $actor->id,
            ]);

            foreach ($data['lines'] as $index => $line) {
                JournalLine::create([
                    'uuid' => (string) Str::uuid(),
                    'journal_entry_id' => $entry->id,
                    'ledger_account_id' => $line['ledger_account_id'],
                    'line_number' => $index + 1,
                    'currency_code' => strtoupper($line['currency_code']),
                    'description' => $line['description'] ?? null,
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                ]);
            }

            app(GovernanceAudit::class)->record(
                $request,
                $actor->id,
                null,
                'ledger.journal.drafted',
                'Journal draft created.',
                null,
                ['journal_uuid' => $entry->uuid, 'entry_number' => $entry->entry_number, 'line_count' => count($data['lines']), 'effective_date' => $data['effective_date']]
            );

            return $entry->load('lines');
        });
    }

    public function postDraft(string $journalUuid, User $actor, Request $request): JournalEntry
    {
        $this->authorize($actor, 'finance.ledger.post');

        return DB::transaction(function () use ($journalUuid, $actor, $request): JournalEntry {
            $entry = JournalEntry::query()->where('uuid', $journalUuid)->lockForUpdate()->firstOrFail();
            if ($entry->status === 'posted') {
                return $entry->load('lines');
            }
            abort_unless($entry->status === 'draft', 409, 'Only draft journal entries can be posted.');
            abort_unless($entry->approval_status === 'approved' && $entry->approved_by !== $entry->created_by, 409, 'A journal must receive independent approval before posting.');

            $period = LedgerPeriod::query()->lockForUpdate()->findOrFail($entry->period_id);
            abort_unless($period->status === 'open' && $entry->effective_date->betweenIncluded($period->starts_on, $period->ends_on), 422, 'The accounting period is closed or does not contain the journal effective date.');

            $lines = $entry->lines()->orderBy('line_number')->get();
            abort_if($lines->count() < 2, 422, 'A posted journal must contain at least two lines.');

            $accountIds = $lines->pluck('ledger_account_id')->unique()->values();
            $accounts = LedgerAccount::query()->whereIn('id', $accountIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $currencyCodes = $lines->pluck('currency_code')->unique()->values();
            $currencies = Currency::query()->whereIn('code', $currencyCodes)->get()->keyBy('code');

            foreach ($lines as $line) {
                abort_unless($this->isValidAmount($line->debit) && $this->isValidAmount($line->credit), 422, 'Journal amounts must be non-negative decimals with at most eight fractional digits.');
                $debitIsZero = $this->isZero($line->debit);
                $creditIsZero = $this->isZero($line->credit);
                abort_if($debitIsZero === $creditIsZero, 422, 'Each journal line must contain exactly one positive debit or credit.');
                $account = $accounts->get($line->ledger_account_id);
                $currency = $currencies->get($line->currency_code);
                abort_unless($account && ($account->status === 'active' || $entry->reversal_of_id !== null) && ! $account->is_control, 422, 'Journal lines must use active, non-control ledger accounts.');
                abort_unless(in_array($account->currency_policy, ['single', 'multi'], true), 422, 'The ledger account has an invalid currency policy.');
                abort_unless($currency && $currency->is_active, 422, 'Journal lines must use active currencies.');
                if ($account->currency_policy === 'single') {
                    abort_unless($account->currency_code === $line->currency_code, 422, 'The journal line currency does not match its single-currency ledger account.');
                }
            }

            $unbalanced = $entry->lines()
                ->select('currency_code')
                ->groupBy('currency_code')
                ->havingRaw('SUM(debit) <> SUM(credit)')
                ->exists();
            abort_if($unbalanced, 422, 'The journal must balance independently in every currency.');

            $entry->forceFill(['status' => 'posted', 'posted_by' => $actor->id, 'posted_at' => now()])->save();

            app(GovernanceAudit::class)->record(
                $request,
                $actor->id,
                null,
                'ledger.journal.posted',
                $entry->description,
                ['status' => 'draft'],
                ['status' => 'posted', 'journal_uuid' => $entry->uuid, 'entry_number' => $entry->entry_number, 'line_count' => $lines->count()]
            );

            return $entry->load('lines');
        });
    }

    public function reverse(string $journalUuid, string $effectiveDate, string $idempotencyKey, User $actor, Request $request): JournalEntry
    {
        $this->authorize($actor, 'finance.ledger.post');
        abort(409, 'Journal reversals are temporarily disabled until a dedicated independent reversal-approval workflow is implemented.');

        return DB::transaction(function () use ($journalUuid, $effectiveDate, $idempotencyKey, $actor, $request): JournalEntry {
            $original = JournalEntry::query()->where('uuid', $journalUuid)->lockForUpdate()->firstOrFail();
            abort_unless($original->status === 'posted', 409, 'Only posted journal entries can be reversed.');

            $existing = JournalEntry::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                abort_unless($existing->reversal_of_id === $original->id && $existing->status === 'posted', 409, 'The reversal idempotency key is already in use.');

                return $existing->load('lines');
            }
            abort_if(JournalEntry::where('reversal_of_id', $original->id)->exists(), 409, 'This journal already has a posted reversal.');

            $lines = $original->lines()->orderBy('line_number')->get();
            $reversalLines = $lines->map(fn (JournalLine $line): array => [
                'ledger_account_id' => $line->ledger_account_id,
                'currency_code' => $line->currency_code,
                'debit' => $line->credit,
                'credit' => $line->debit,
                'description' => $line->description,
            ])->all();

            $draft = $this->createDraft([
                'description' => 'Reversal of '.$original->entry_number.': '.$original->description,
                'effective_date' => $effectiveDate,
                'idempotency_key' => $idempotencyKey,
                'source_type' => 'journal_reversal',
                'source_reference' => $original->uuid,
                'lines' => $reversalLines,
            ], $actor, $request);

            abort_if($draft->status !== 'draft', 409, 'The reversal draft is not available for posting.');
            $draft->forceFill(['reversal_of_id' => $original->id])->save();

            return $this->postDraft($draft->uuid, $actor, $request);
        });
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->hasRole('super-admin') || $actor->hasPermissionTo($permission), 403, 'You are not authorized to perform this ledger operation.');
    }

    private function isValidAmount(string|int $amount): bool
    {
        return preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,8})?$/D', (string) $amount) === 1;
    }

    private function isZero(string|int $amount): bool
    {
        return preg_match('/[1-9]/', (string) $amount) !== 1;
    }
}
