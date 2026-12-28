<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\LedgerPeriod;
use App\Models\Role;
use App\Models\User;
use App\Services\CompanyFinancialAnalytics;
use App\Services\FinanceControlService;
use App\Services\JournalPostingService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class LedgerPostingTest extends TestCase
{
    use RefreshDatabase;

    private function setUpLedger(): array
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::create([
            'name' => 'Ledger Administrator',
            'email' => 'ledger-admin@example.test',
            'password' => Hash::make('StrongPassword!234'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $superAdmin = Role::where('slug', 'super-admin')->firstOrFail();
        $admin->roles()->attach($superAdmin);
        $reviewer = User::create([
            'name' => 'Independent Reviewer',
            'email' => 'ledger-reviewer@example.test',
            'password' => Hash::make('StrongPassword!234'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $reviewer->roles()->attach($superAdmin);

        Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'minor_units' => 2, 'is_active' => true]);
        Currency::create(['code' => 'EUR', 'name' => 'Euro', 'minor_units' => 2, 'is_active' => true]);

        $period = LedgerPeriod::create([
            'uuid' => (string) Str::uuid(),
            'label' => 'Test period',
            'starts_on' => now()->startOfMonth()->toDateString(),
            'ends_on' => now()->endOfMonth()->toDateString(),
            'status' => 'open',
            'opened_by' => $admin->id,
        ]);

        return [
            'admin' => $admin,
            'reviewer' => $reviewer,
            'period' => $period,
            'debitAccount' => $this->account('1000-CASH', 'Cash'),
            'creditAccount' => $this->account('3000-CAPITAL', 'Capital'),
        ];
    }

    private function account(string $code, string $name, string $policy = 'multi', ?string $currency = null): LedgerAccount
    {
        return LedgerAccount::create([
            'uuid' => (string) Str::uuid(),
            'code' => $code,
            'name' => $name,
            'account_type' => 'asset',
            'normal_balance' => 'debit',
            'currency_policy' => $policy,
            'currency_code' => $currency,
            'is_control' => false,
            'is_system' => false,
            'status' => 'active',
        ]);
    }

    private function request(): Request
    {
        return Request::create('/finance/ledger', 'POST', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_USER_AGENT' => 'PHPUnit',
        ]);
    }

    private function approve(JournalEntry $draft, User $maker, User $reviewer): void
    {
        $request = $this->request();
        app(FinanceControlService::class)->submitJournal($draft->uuid, $maker, $request);
        app(FinanceControlService::class)->reviewJournal($draft->uuid, 'approve', 'Independent review confirms supporting evidence.', $reviewer, $request);
    }

    private function payload(LedgerAccount $debitAccount, LedgerAccount $creditAccount, string $key = 'journal-idempotency-key-001'): array
    {
        return [
            'description' => 'Initial capital funding',
            'effective_date' => now()->toDateString(),
            'idempotency_key' => $key,
            'source_type' => 'manual_journal',
            'source_reference' => 'TEST-REF-001',
            'lines' => [
                ['ledger_account_id' => $debitAccount->id, 'currency_code' => 'USD', 'debit' => '125.50000000', 'credit' => '0.00000000'],
                ['ledger_account_id' => $creditAccount->id, 'currency_code' => 'USD', 'debit' => '0.00000000', 'credit' => '125.50000000'],
            ],
        ];
    }

    public function test_balanced_journal_can_be_posted_and_is_immutable_after_posting(): void
    {
        $ledger = $this->setUpLedger();
        $service = app(JournalPostingService::class);
        $draft = $service->createDraft($this->payload($ledger['debitAccount'], $ledger['creditAccount']), $ledger['admin'], $this->request());

        $this->assertSame('draft', $draft->status);
        $this->approve($draft, $ledger['admin'], $ledger['reviewer']);
        $posted = $service->postDraft($draft->uuid, $ledger['admin'], $this->request());

        $this->assertSame('posted', $posted->fresh()->status);
        $this->assertNotNull($posted->fresh()->posted_at);
        $this->assertSame($ledger['admin']->id, $posted->fresh()->posted_by);
        $this->assertDatabaseHas('audit_logs', ['event' => 'ledger.journal.posted']);
    }

    public function test_unbalanced_journal_is_rejected_and_remains_a_draft(): void
    {
        $ledger = $this->setUpLedger();
        $service = app(JournalPostingService::class);
        $payload = $this->payload($ledger['debitAccount'], $ledger['creditAccount']);
        $payload['lines'][1]['credit'] = '120.00000000';
        $draft = $service->createDraft($payload, $ledger['admin'], $this->request());

        $this->approve($draft, $ledger['admin'], $ledger['reviewer']);
        try {
            $service->postDraft($draft->uuid, $ledger['admin'], $this->request());
            $this->fail('An unbalanced journal should not post.');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }

        $this->assertSame('draft', $draft->fresh()->status);
    }

    public function test_balancing_in_one_currency_cannot_offset_another_currency(): void
    {
        $ledger = $this->setUpLedger();
        $service = app(JournalPostingService::class);
        $payload = $this->payload($ledger['debitAccount'], $ledger['creditAccount']);
        $payload['lines'][1]['currency_code'] = 'EUR';
        $draft = $service->createDraft($payload, $ledger['admin'], $this->request());

        $this->approve($draft, $ledger['admin'], $ledger['reviewer']);
        $this->expectException(HttpException::class);
        $service->postDraft($draft->uuid, $ledger['admin'], $this->request());
    }

    public function test_idempotency_key_returns_the_existing_draft_for_the_same_payload(): void
    {
        $ledger = $this->setUpLedger();
        $service = app(JournalPostingService::class);
        $payload = $this->payload($ledger['debitAccount'], $ledger['creditAccount']);
        $first = $service->createDraft($payload, $ledger['admin'], $this->request());
        $second = $service->createDraft($payload, $ledger['admin'], $this->request());

        $this->assertSame($first->id, $second->id);
        $this->assertDatabaseCount('journal_entries', 1);
    }

    public function test_reversal_is_blocked_until_independent_reversal_review_is_available(): void
    {
        $ledger = $this->setUpLedger();
        $service = app(JournalPostingService::class);
        $original = $service->createDraft($this->payload($ledger['debitAccount'], $ledger['creditAccount']), $ledger['admin'], $this->request());
        $this->approve($original, $ledger['admin'], $ledger['reviewer']);
        $service->postDraft($original->uuid, $ledger['admin'], $this->request());

        $this->expectException(HttpException::class);
        $service->reverse($original->uuid, now()->toDateString(), 'journal-reversal-idempotency-001', $ledger['admin'], $this->request());
    }

    public function test_journal_maker_cannot_approve_their_own_submission(): void
    {
        $ledger = $this->setUpLedger();
        $draft = app(JournalPostingService::class)->createDraft($this->payload($ledger['debitAccount'], $ledger['creditAccount']), $ledger['admin'], $this->request());
        $controls = app(FinanceControlService::class);
        $controls->submitJournal($draft->uuid, $ledger['admin'], $this->request());

        $this->expectException(HttpException::class);
        $controls->reviewJournal($draft->uuid, 'approve', 'Attempted self-approval is prohibited.', $ledger['admin'], $this->request());
    }

    public function test_accounting_periods_cannot_overlap(): void
    {
        $ledger = $this->setUpLedger();
        $controls = app(FinanceControlService::class);

        $this->expectException(HttpException::class);
        $controls->createPeriod([
            'label' => 'Overlapping period',
            'starts_on' => now()->startOfMonth()->addDays(10)->toDateString(),
            'ends_on' => now()->endOfMonth()->toDateString(),
        ], $ledger['admin'], $this->request());
    }

    public function test_rejected_journal_is_voided_and_does_not_block_period_close(): void
    {
        $ledger = $this->setUpLedger();
        $draft = app(JournalPostingService::class)->createDraft($this->payload($ledger['debitAccount'], $ledger['creditAccount']), $ledger['admin'], $this->request());
        $controls = app(FinanceControlService::class);
        $controls->submitJournal($draft->uuid, $ledger['admin'], $this->request());
        $rejected = $controls->reviewJournal($draft->uuid, 'reject', 'Supporting evidence is insufficient.', $ledger['reviewer'], $this->request());

        $this->assertSame('void', $rejected->status);
        $this->assertSame('rejected', $rejected->approval_status);

        $closed = $controls->closePeriod($ledger['period']->id, $ledger['admin'], $this->request());
        $this->assertSame('closed', $closed->status);
    }

    public function test_trial_balance_uses_posted_entries_only_and_separates_opening_from_period_activity(): void
    {
        $ledger = $this->setUpLedger();
        $posting = app(JournalPostingService::class);
        $openingDate = now()->startOfMonth()->addDays(1)->toDateString();
        $periodDate = now()->toDateString();

        $openingPayload = $this->payload($ledger['debitAccount'], $ledger['creditAccount'], 'analytics-opening-entry-001');
        $openingPayload['effective_date'] = $openingDate;
        $opening = $posting->createDraft($openingPayload, $ledger['admin'], $this->request());
        $this->approve($opening, $ledger['admin'], $ledger['reviewer']);
        $posting->postDraft($opening->uuid, $ledger['admin'], $this->request());

        $offsetPayload = $this->payload($ledger['creditAccount'], $ledger['debitAccount'], 'analytics-opening-offset-001');
        $offsetPayload['effective_date'] = $openingDate;
        $offsetPayload['lines'][0]['debit'] = '25.00000000';
        $offsetPayload['lines'][1]['credit'] = '25.00000000';
        $offset = $posting->createDraft($offsetPayload, $ledger['admin'], $this->request());
        $this->approve($offset, $ledger['admin'], $ledger['reviewer']);
        $posting->postDraft($offset->uuid, $ledger['admin'], $this->request());

        $periodPayload = $this->payload($ledger['debitAccount'], $ledger['creditAccount'], 'analytics-period-entry-001');
        $periodPayload['effective_date'] = $periodDate;
        $periodPayload['lines'][0]['debit'] = '25.00000000';
        $periodPayload['lines'][1]['credit'] = '25.00000000';
        $period = $posting->createDraft($periodPayload, $ledger['admin'], $this->request());
        $this->approve($period, $ledger['admin'], $ledger['reviewer']);
        $posting->postDraft($period->uuid, $ledger['admin'], $this->request());

        $unpostedPayload = $this->payload($ledger['debitAccount'], $ledger['creditAccount'], 'analytics-unposted-entry-001');
        $unpostedPayload['effective_date'] = $periodDate;
        $unposted = $posting->createDraft($unpostedPayload, $ledger['admin'], $this->request());

        $rows = app(CompanyFinancialAnalytics::class)->trialBalance(now()->startOfMonth()->addDays(5)->toDateString(), $periodDate, 'USD');
        $cash = collect($rows)->firstWhere('account_id', $ledger['debitAccount']->id);

        $this->assertNotNull($cash);
        $normalize = fn ($value): string => rtrim(rtrim((string) $value, '0'), '.');
        $this->assertSame('100.5', $normalize($cash['opening_debit']));
        $this->assertSame('25', $normalize($cash['period_debit']));
        $this->assertSame('150.5', $normalize($cash['closing_debit']));
        $this->assertSame('draft', $unposted->fresh()->status);
    }

    public function test_balance_sheet_summary_uses_only_posted_asset_liability_and_equity_accounts(): void
    {
        $ledger = $this->setUpLedger();
        $ledger['creditAccount']->update(['account_type' => 'equity']);
        $posting = app(JournalPostingService::class);
        $draft = $posting->createDraft($this->payload($ledger['debitAccount'], $ledger['creditAccount']), $ledger['admin'], $this->request());
        $this->approve($draft, $ledger['admin'], $ledger['reviewer']);
        $posting->postDraft($draft->uuid, $ledger['admin'], $this->request());

        $summary = app(CompanyFinancialAnalytics::class)->balanceSheetSummary(now()->toDateString(), 'USD');

        $asset = $summary->firstWhere('account_type', 'asset');
        $equity = $summary->firstWhere('account_type', 'equity');
        $this->assertNotNull($asset);
        $this->assertNotNull($equity);
        $normalize = fn ($value): string => rtrim(rtrim((string) $value, '0'), '.');
        $this->assertSame('125.5', $normalize($asset->closing_debit));
        $this->assertSame('125.5', $normalize($equity->closing_credit));
    }

}
