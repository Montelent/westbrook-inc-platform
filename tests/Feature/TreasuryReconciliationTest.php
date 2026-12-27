<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Currency;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\LedgerPeriod;
use App\Models\Role;
use App\Models\User;
use App\Services\TreasuryReconciliationService;
use App\Services\TreasuryStatementService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TreasuryReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private function fixtures(): array
    {
        Storage::fake('local');
        $this->seed(RolePermissionSeeder::class);
        $maker = $this->user('recon-maker@example.test');
        $reviewer = $this->user('recon-reviewer@example.test');
        $maker->roles()->attach(Role::where('slug', 'super-admin')->firstOrFail());
        $reviewer->roles()->attach(Role::where('slug', 'super-admin')->firstOrFail());

        Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'minor_units' => 2, 'is_active' => true]);
        $cashAccount = $this->ledgerAccount('1100-RECON-CASH', 'Reconciliation Cash');
        $offsetAccount = $this->ledgerAccount('5000-RECON-OFFSET', 'Reconciliation Offset');
        LedgerPeriod::create([
            'uuid' => (string) Str::uuid(),
            'label' => 'Reconciliation January 2027',
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-01-31',
            'status' => 'open',
            'opened_by' => $maker->id,
        ]);

        $request = $this->request();
        $statementService = app(TreasuryStatementService::class);
        $bankAccount = $statementService->createBankAccount([
            'name' => 'Operating USD',
            'institution_name' => 'Example Bank',
            'masked_reference' => '**** 1234',
            'currency_code' => 'USD',
            'ledger_account_id' => $cashAccount->id,
        ], $maker, $request);
        $csv = implode("\n", [
            'transaction_date,value_date,reference,description,currency_code,amount',
            '2027-01-10,2027-01-10,DEP-100,Incoming settlement,USD,100.00',
            '2027-01-11,2027-01-11,FEE-005,Service fee,USD,-5.00',
        ]);
        $file = UploadedFile::fake()->createWithContent('statement.csv', $csv);
        $import = $statementService->importCsv($bankAccount, $file, '2027-01-01', '2027-01-31', $maker, $request);

        return [
            'maker' => $maker,
            'reviewer' => $reviewer,
            'cashAccount' => $cashAccount,
            'offsetAccount' => $offsetAccount,
            'bankAccount' => $bankAccount,
            'statementLines' => $import->lines,
            'reconciliationService' => app(TreasuryReconciliationService::class),
            'request' => $request,
        ];
    }

    private function user(string $email): User
    {
        return User::create([
            'name' => 'Treasury Reconciliation User',
            'email' => $email,
            'password' => Hash::make('StrongPassword!234'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }

    private function ledgerAccount(string $code, string $name): LedgerAccount
    {
        return LedgerAccount::create([
            'uuid' => (string) Str::uuid(),
            'code' => $code,
            'name' => $name,
            'account_type' => 'asset',
            'normal_balance' => 'debit',
            'currency_policy' => 'single',
            'currency_code' => 'USD',
            'is_control' => false,
            'is_system' => false,
            'status' => 'active',
        ]);
    }

    private function request(): Request
    {
        return Request::create('/finance/treasury', 'POST', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_USER_AGENT' => 'PHPUnit',
        ]);
    }

    private function journalLines(array $fixtures): array
    {
        $entry = JournalEntry::create([
            'uuid' => (string) Str::uuid(),
            'entry_number' => 'RECON-'.Str::upper((string) Str::ulid()),
            'description' => 'Posted bank settlement and fee',
            'effective_date' => '2027-01-10',
            'period_id' => LedgerPeriod::firstOrFail()->id,
            'status' => 'draft',
            'idempotency_key' => 'recon-'.Str::lower((string) Str::ulid()),
            'payload_hash' => hash('sha256', Str::random(32)),
            'source_type' => 'treasury-test',
            'source_reference' => 'BANK-SETTLEMENT-001',
            'created_by' => $fixtures['maker']->id,
        ]);
        $entry->forceFill([
            'approval_status' => 'approved',
            'approved_by' => $fixtures['reviewer']->id,
            'approved_at' => now(),
        ])->save();

        $inflow = JournalLine::create([
            'uuid' => (string) Str::uuid(),
            'journal_entry_id' => $entry->id,
            'ledger_account_id' => $fixtures['cashAccount']->id,
            'line_number' => 1,
            'currency_code' => 'USD',
            'description' => 'Bank settlement inflow',
            'debit' => '100.00000000',
            'credit' => '0.00000000',
        ]);
        JournalLine::create([
            'uuid' => (string) Str::uuid(),
            'journal_entry_id' => $entry->id,
            'ledger_account_id' => $fixtures['offsetAccount']->id,
            'line_number' => 2,
            'currency_code' => 'USD',
            'description' => 'Settlement counter-entry',
            'debit' => '0.00000000',
            'credit' => '100.00000000',
        ]);
        $outflow = JournalLine::create([
            'uuid' => (string) Str::uuid(),
            'journal_entry_id' => $entry->id,
            'ledger_account_id' => $fixtures['cashAccount']->id,
            'line_number' => 3,
            'currency_code' => 'USD',
            'description' => 'Bank fee outflow',
            'debit' => '0.00000000',
            'credit' => '5.00000000',
        ]);
        JournalLine::create([
            'uuid' => (string) Str::uuid(),
            'journal_entry_id' => $entry->id,
            'ledger_account_id' => $fixtures['offsetAccount']->id,
            'line_number' => 4,
            'currency_code' => 'USD',
            'description' => 'Fee counter-entry',
            'debit' => '5.00000000',
            'credit' => '0.00000000',
        ]);

        $entry->forceFill(['status' => 'posted', 'posted_by' => $fixtures['reviewer']->id, 'posted_at' => now()])->save();

        return ['inflow' => $inflow, 'outflow' => $outflow];
    }

    public function test_reconciliation_requires_exact_matches_or_reasoned_exclusions_and_independent_approval(): void
    {
        $fixtures = $this->fixtures();
        $journalLines = $this->journalLines($fixtures);
        $reconciliation = $fixtures['reconciliationService']->create([
            'bank_account_id' => $fixtures['bankAccount']->id,
            'start_date' => '2027-01-01',
            'end_date' => '2027-01-31',
        ], $fixtures['maker'], $fixtures['request']);

        $statementLines = $reconciliation->statementLines->sortBy('line_number')->values();
        $matched = $fixtures['reconciliationService']->matchLine($reconciliation->uuid, $statementLines[0]->id, $journalLines['inflow']->id, $fixtures['maker'], $fixtures['request']);
        $excluded = $fixtures['reconciliationService']->excludeLine($reconciliation->uuid, $statementLines[1]->id, 'Bank fee is documented for follow-up.', $fixtures['maker'], $fixtures['request']);
        $this->assertSame('matched', $matched->status);
        $this->assertSame('excluded', $excluded->status);

        $submitted = $fixtures['reconciliationService']->submit($reconciliation->uuid, $fixtures['maker'], $fixtures['request']);
        $this->assertSame('in_review', $submitted->status);

        $approved = $fixtures['reconciliationService']->review($reconciliation->uuid, 'approve', 'Statement evidence and exceptions reviewed independently.', $fixtures['reviewer'], $fixtures['request']);
        $this->assertSame('approved', $approved->status);
        $this->assertSame($fixtures['reviewer']->id, $approved->reviewed_by);
        $this->assertSame('Bank fee is documented for follow-up.', $excluded->exclusion_reason);

        $approved->review_note = 'Attempted edit after approval.';
        $this->expectException(LogicException::class);
        $approved->save();
    }

    public function test_reconciliation_cannot_be_submitted_with_unmatched_lines(): void
    {
        $fixtures = $this->fixtures();
        $reconciliation = $fixtures['reconciliationService']->create([
            'bank_account_id' => $fixtures['bankAccount']->id,
            'start_date' => '2027-01-01',
            'end_date' => '2027-01-31',
        ], $fixtures['maker'], $fixtures['request']);

        $this->expectException(HttpException::class);
        $fixtures['reconciliationService']->submit($reconciliation->uuid, $fixtures['maker'], $fixtures['request']);
    }

    public function test_reconciliation_preparer_cannot_review_their_own_submission(): void
    {
        $fixtures = $this->fixtures();
        $reconciliation = $fixtures['reconciliationService']->create([
            'bank_account_id' => $fixtures['bankAccount']->id,
            'start_date' => '2027-01-01',
            'end_date' => '2027-01-31',
        ], $fixtures['maker'], $fixtures['request']);
        foreach ($reconciliation->statementLines as $line) {
            $fixtures['reconciliationService']->excludeLine($reconciliation->uuid, $line->id, 'Documented pending bank-side item.', $fixtures['maker'], $fixtures['request']);
        }
        $fixtures['reconciliationService']->submit($reconciliation->uuid, $fixtures['maker'], $fixtures['request']);

        $this->expectException(HttpException::class);
        $fixtures['reconciliationService']->review($reconciliation->uuid, 'approve', 'I reviewed my own reconciliation.', $fixtures['maker'], $fixtures['request']);
    }

    public function test_overlapping_reconciliation_periods_are_rejected(): void
    {
        $fixtures = $this->fixtures();
        $fixtures['reconciliationService']->create([
            'bank_account_id' => $fixtures['bankAccount']->id,
            'start_date' => '2027-01-01',
            'end_date' => '2027-01-31',
        ], $fixtures['maker'], $fixtures['request']);

        $this->expectException(HttpException::class);
        $fixtures['reconciliationService']->create([
            'bank_account_id' => $fixtures['bankAccount']->id,
            'start_date' => '2027-01-15',
            'end_date' => '2027-01-25',
        ], $fixtures['maker'], $fixtures['request']);
    }

    public function test_a_ledger_line_with_a_different_amount_cannot_be_matched(): void
    {
        $fixtures = $this->fixtures();
        $journalLines = $this->journalLines($fixtures);
        $reconciliation = $fixtures['reconciliationService']->create([
            'bank_account_id' => $fixtures['bankAccount']->id,
            'start_date' => '2027-01-01',
            'end_date' => '2027-01-31',
        ], $fixtures['maker'], $fixtures['request']);

        $this->expectException(HttpException::class);
        $fixtures['reconciliationService']->matchLine($reconciliation->uuid, $reconciliation->statementLines->first()->id, $journalLines['outflow']->id, $fixtures['maker'], $fixtures['request']);
    }

    public function test_rejected_reconciliation_can_be_corrected_and_resubmitted_with_fresh_review(): void
    {
        $fixtures = $this->fixtures();
        $reconciliation = $fixtures['reconciliationService']->create([
            'bank_account_id' => $fixtures['bankAccount']->id,
            'start_date' => '2027-01-01',
            'end_date' => '2027-01-31',
        ], $fixtures['maker'], $fixtures['request']);
        foreach ($reconciliation->statementLines as $line) {
            $fixtures['reconciliationService']->excludeLine($reconciliation->uuid, $line->id, 'Documented pending bank-side item.', $fixtures['maker'], $fixtures['request']);
        }

        $fixtures['reconciliationService']->submit($reconciliation->uuid, $fixtures['maker'], $fixtures['request']);
        $returned = $fixtures['reconciliationService']->review($reconciliation->uuid, 'reject', 'Please attach supporting evidence for the exceptions.', $fixtures['reviewer'], $fixtures['request']);
        $this->assertSame('draft', $returned->status);

        $resubmitted = $fixtures['reconciliationService']->submit($reconciliation->uuid, $fixtures['maker'], $fixtures['request']);
        $this->assertSame('in_review', $resubmitted->status);
        $this->assertNull($resubmitted->reviewed_by);
        $this->assertNull($resubmitted->reviewed_at);
        $this->assertNull($resubmitted->review_note);

        $approved = $fixtures['reconciliationService']->review($reconciliation->uuid, 'approve', 'Corrected evidence independently reviewed and accepted.', $fixtures['reviewer'], $fixtures['request']);
        $this->assertSame('approved', $approved->status);
    }

    public function test_statement_lines_are_locked_after_reconciliation_submission(): void
    {
        $fixtures = $this->fixtures();
        $reconciliation = $fixtures['reconciliationService']->create([
            'bank_account_id' => $fixtures['bankAccount']->id,
            'start_date' => '2027-01-01',
            'end_date' => '2027-01-31',
        ], $fixtures['maker'], $fixtures['request']);
        foreach ($reconciliation->statementLines as $line) {
            $fixtures['reconciliationService']->excludeLine($reconciliation->uuid, $line->id, 'Documented pending bank-side item.', $fixtures['maker'], $fixtures['request']);
        }
        $fixtures['reconciliationService']->submit($reconciliation->uuid, $fixtures['maker'], $fixtures['request']);

        $line = $reconciliation->statementLines()->firstOrFail();
        $line->status = 'unmatched';
        $this->expectException(LogicException::class);
        $line->save();
    }

}
