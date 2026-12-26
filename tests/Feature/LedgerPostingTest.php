<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\LedgerPeriod;
use App\Models\Role;
use App\Models\User;
use App\Services\FinanceControlService;
use App\Services\JournalPostingService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class LedgerPostingTest extends TestCase
{
    use RefreshDatabase;

    private array $ledger = [];

    private function setUpLedger(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->ledger['admin'] = User::create([
            'name' => 'Ledger Administrator',
            'email' => 'ledger-admin@example.test',
            'password' => Hash::make('StrongPassword!234'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $superAdmin = Role::where('slug', 'super-admin')->firstOrFail();
        $this->ledger['admin']->roles()->attach($superAdmin);
        $this->ledger['reviewer'] = User::create([
            'name' => 'Independent Reviewer',
            'email' => 'ledger-reviewer@example.test',
            'password' => Hash::make('StrongPassword!234'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $this->ledger['reviewer']->roles()->attach($superAdmin);

        Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'minor_units' => 2, 'is_active' => true]);
        Currency::create(['code' => 'EUR', 'name' => 'Euro', 'minor_units' => 2, 'is_active' => true]);

        $this->ledger['period'] = LedgerPeriod::create([
            'uuid' => (string) Str::uuid(),
            'label' => 'Test period',
            'starts_on' => now()->startOfMonth()->toDateString(),
            'ends_on' => now()->endOfMonth()->toDateString(),
            'status' => 'open',
            'opened_by' => $this->ledger['admin']->id,
        ]);

        $this->ledger['debitAccount'] = $this->account('1000-CASH', 'Cash');
        $this->ledger['creditAccount'] = $this->account('3000-CAPITAL', 'Capital');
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

    private function normalizeDecimal(string|int|float $amount): string
    {
        return rtrim(rtrim((string) $amount, '0'), '.');
    }

    private function approve(JournalEntry $draft): void
    {
        $request = $this->request();
        app(FinanceControlService::class)->submitJournal($draft->uuid, $this->ledger['admin'], $request);
        app(FinanceControlService::class)->reviewJournal($draft->uuid, 'approve', 'Independent review confirms supporting evidence.', $this->ledger['reviewer'], $request);
    }

    private function payload(string $key = 'journal-idempotency-key-001'): array
    {
        return [
            'description' => 'Initial capital funding',
            'effective_date' => now()->toDateString(),
            'idempotency_key' => $key,
            'source_type' => 'manual_journal',
            'source_reference' => 'TEST-REF-001',
            'lines' => [
                ['ledger_account_id' => $this->ledger['debitAccount']->id, 'currency_code' => 'USD', 'debit' => '125.50000000', 'credit' => '0.00000000'],
                ['ledger_account_id' => $this->ledger['creditAccount']->id, 'currency_code' => 'USD', 'debit' => '0.00000000', 'credit' => '125.50000000'],
            ],
        ];
    }

    public function test_balanced_journal_can_be_posted_and_is_immutable_after_posting(): void
    {
        $this->setUpLedger();
        $service = app(JournalPostingService::class);
        $draft = $service->createDraft($this->payload(), $this->ledger['admin'], $this->request());

        $this->assertSame('draft', $draft->status);
        $this->approve($draft);
        $posted = $service->postDraft($draft->uuid, $this->ledger['admin'], $this->request());

        $this->assertSame('posted', $posted->fresh()->status);
        $this->assertNotNull($posted->fresh()->posted_at);
        $this->assertSame($this->ledger['admin']->id, $posted->fresh()->posted_by);
        $this->assertDatabaseHas('audit_logs', ['event' => 'ledger.journal.posted']);

        $this->expectException(LogicException::class);
        $posted->update(['description' => 'Tampered posted journal']);
    }

    public function test_unbalanced_journal_is_rejected_and_remains_a_draft(): void
    {
        $this->setUpLedger();
        $service = app(JournalPostingService::class);
        $payload = $this->payload();
        $payload['lines'][1]['credit'] = '120.00000000';
        $draft = $service->createDraft($payload, $this->ledger['admin'], $this->request());

        $this->approve($draft);
        try {
            $service->postDraft($draft->uuid, $this->ledger['admin'], $this->request());
            $this->fail('An unbalanced journal should not post.');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }

        $this->assertSame('draft', $draft->fresh()->status);
    }

    public function test_balancing_in_one_currency_cannot_offset_another_currency(): void
    {
        $this->setUpLedger();
        $service = app(JournalPostingService::class);
        $payload = $this->payload();
        $payload['lines'][1]['currency_code'] = 'EUR';
        $draft = $service->createDraft($payload, $this->ledger['admin'], $this->request());

        $this->approve($draft);
        $this->expectException(HttpException::class);
        $service->postDraft($draft->uuid, $this->ledger['admin'], $this->request());
    }

    public function test_idempotency_key_returns_the_existing_draft_for_the_same_payload(): void
    {
        $this->setUpLedger();
        $service = app(JournalPostingService::class);
        $first = $service->createDraft($this->payload(), $this->ledger['admin'], $this->request());
        $second = $service->createDraft($this->payload(), $this->ledger['admin'], $this->request());

        $this->assertSame($first->id, $second->id);
        $this->assertDatabaseCount('journal_entries', 1);
    }

    public function test_reversal_is_blocked_until_independent_reversal_review_is_available(): void
    {
        $this->setUpLedger();
        $service = app(JournalPostingService::class);
        $original = $service->createDraft($this->payload(), $this->ledger['admin'], $this->request());
        $this->approve($original);
        $service->postDraft($original->uuid, $this->ledger['admin'], $this->request());

        $this->expectException(HttpException::class);
        $service->reverse($original->uuid, now()->toDateString(), 'journal-reversal-idempotency-001', $this->ledger['admin'], $this->request());
    }

    public function test_journal_maker_cannot_approve_their_own_submission(): void
    {
        $this->setUpLedger();
        $draft = app(JournalPostingService::class)->createDraft($this->payload(), $this->ledger['admin'], $this->request());
        $controls = app(FinanceControlService::class);
        $controls->submitJournal($draft->uuid, $this->ledger['admin'], $this->request());

        $this->expectException(HttpException::class);
        $controls->reviewJournal($draft->uuid, 'approve', 'Attempted self-approval is prohibited.', $this->ledger['admin'], $this->request());
    }

    public function test_accounting_periods_cannot_overlap(): void
    {
        $this->setUpLedger();
        $controls = app(FinanceControlService::class);

        $this->expectException(HttpException::class);
        $controls->createPeriod([
            'label' => 'Overlapping period',
            'starts_on' => now()->startOfMonth()->addDays(10)->toDateString(),
            'ends_on' => now()->endOfMonth()->toDateString(),
        ], $this->ledger['admin'], $this->request());
    }

}
