<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Currency;
use App\Models\LedgerAccount;
use App\Models\Role;
use App\Models\User;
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

class TreasuryStatementTest extends TestCase
{
    use RefreshDatabase;

    private function fixtures(): array
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::create([
            'name' => 'Treasury Administrator',
            'email' => 'treasury-admin@example.test',
            'password' => Hash::make('StrongPassword!234'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $user->roles()->attach(Role::where('slug', 'super-admin')->firstOrFail());
        Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'minor_units' => 2, 'is_active' => true]);
        Currency::create(['code' => 'EUR', 'name' => 'Euro', 'minor_units' => 2, 'is_active' => true]);

        $cashAccount = LedgerAccount::create([
            'uuid' => (string) Str::uuid(),
            'code' => '1100-BANK-USD',
            'name' => 'Operating Bank USD',
            'account_type' => 'asset',
            'normal_balance' => 'debit',
            'currency_policy' => 'single',
            'currency_code' => 'USD',
            'is_control' => false,
            'is_system' => false,
            'status' => 'active',
        ]);

        $otherCashAccount = LedgerAccount::create([
            'uuid' => (string) Str::uuid(),
            'code' => '1200-BANK-OTHER',
            'name' => 'Secondary Cash Account',
            'account_type' => 'asset',
            'normal_balance' => 'debit',
            'currency_policy' => 'single',
            'currency_code' => 'USD',
            'is_control' => false,
            'is_system' => false,
            'status' => 'active',
        ]);

        return ['user' => $user, 'cashAccount' => $cashAccount, 'otherCashAccount' => $otherCashAccount, 'service' => app(TreasuryStatementService::class)];
    }

    private function request(): Request
    {
        return Request::create('/finance/treasury', 'POST', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_USER_AGENT' => 'PHPUnit',
        ]);
    }

    private function bankAccount(array $fixtures): BankAccount
    {
        return $fixtures['service']->createBankAccount([
            'name' => 'Operating Account',
            'institution_name' => 'Example Bank',
            'masked_reference' => '•••• 1234',
            'currency_code' => 'USD',
            'ledger_account_id' => $fixtures['cashAccount']->id,
        ], $fixtures['user'], $this->request());
    }

    public function test_bank_account_requires_masked_reference_and_matching_cash_ledger_account(): void
    {
        $fixtures = $this->fixtures();

        $bankAccount = $this->bankAccount($fixtures);
        $this->assertSame('USD', $bankAccount->currency_code);
        $this->assertSame($fixtures['cashAccount']->id, $bankAccount->ledger_account_id);
        $this->assertDatabaseHas('bank_accounts', ['masked_reference' => '•••• 1234']);

        $this->expectException(HttpException::class);
        $fixtures['service']->createBankAccount([
            'name' => 'Wrong Currency',
            'institution_name' => 'Example Bank',
            'masked_reference' => '**** 5678',
            'currency_code' => 'EUR',
            'ledger_account_id' => $fixtures['otherCashAccount']->id,
        ], $fixtures['user'], $this->request());
    }

    public function test_canonical_csv_import_is_private_and_idempotent(): void
    {
        Storage::fake('local');
        $fixtures = $this->fixtures();
        $bankAccount = $this->bankAccount($fixtures);
        $csv = implode("\n", [
            'transaction_date,value_date,reference,description,currency_code,amount',
            '2027-01-03,2027-01-03,DEP-001,Client deposit,USD,100.50000000',
            '2027-01-04,2027-01-05,FEE-001,Bank fee,USD,-5.25000000',
        ]);
        $file = UploadedFile::fake()->createWithContent('january.csv', $csv);

        $first = $fixtures['service']->importCsv($bankAccount, $file, '2027-01-01', '2027-01-31', $fixtures['user'], $this->request());
        $second = $fixtures['service']->importCsv($bankAccount, $file, '2027-01-01', '2027-01-31', $fixtures['user'], $this->request());

        $this->assertSame($first->id, $second->id);
        $this->assertSame(2, $first->record_count);
        $this->assertSame(2, $first->lines()->count());
        $this->assertSame('unmatched', $first->lines()->first()->status);
        $this->assertSame('100.5', (string) $first->lines()->first()->amount);
        Storage::disk('local')->assertExists($first->storage_path);
        $this->assertDatabaseCount('statement_imports', 1);
        $this->assertDatabaseCount('statement_lines', 2);

        $this->expectException(HttpException::class);
        $fixtures['service']->importCsv($bankAccount, $file, '2027-02-01', '2027-02-28', $fixtures['user'], $this->request());
    }

    public function test_import_rejects_wrong_currency_and_malformed_amounts(): void
    {
        Storage::fake('local');
        $fixtures = $this->fixtures();
        $bankAccount = $this->bankAccount($fixtures);
        $csv = implode("\n", [
            'transaction_date,value_date,reference,description,currency_code,amount',
            '2027-01-03,2027-01-03,DEP-001,Wrong currency,EUR,100.00',
        ]);
        $file = UploadedFile::fake()->createWithContent('wrong-currency.csv', $csv);

        $this->expectException(HttpException::class);
        $fixtures['service']->importCsv($bankAccount, $file, '2027-01-01', '2027-01-31', $fixtures['user'], $this->request());
    }

    public function test_import_rejects_zero_amounts(): void
    {
        Storage::fake('local');
        $fixtures = $this->fixtures();
        $bankAccount = $this->bankAccount($fixtures);
        $csv = implode("\n", [
            'transaction_date,value_date,reference,description,currency_code,amount',
            '2027-01-03,2027-01-03,DEP-001,Zero transaction,USD,0.00000000',
        ]);
        $file = UploadedFile::fake()->createWithContent('zero.csv', $csv);

        $this->expectException(HttpException::class);
        $fixtures['service']->importCsv($bankAccount, $file, '2027-01-01', '2027-01-31', $fixtures['user'], $this->request());
    }

    public function test_imported_statement_lines_cannot_be_changed_through_eloquent(): void
    {
        Storage::fake('local');
        $fixtures = $this->fixtures();
        $bankAccount = $this->bankAccount($fixtures);
        $csv = implode("\n", [
            'transaction_date,value_date,reference,description,currency_code,amount',
            '2027-01-03,2027-01-03,DEP-002,Original row,USD,15.00',
        ]);
        $file = UploadedFile::fake()->createWithContent('immutable.csv', $csv);
        $import = $fixtures['service']->importCsv($bankAccount, $file, '2027-01-01', '2027-01-31', $fixtures['user'], $this->request());
        $line = $import->lines()->firstOrFail();
        $line->description = 'Changed row';

        $this->expectException(LogicException::class);
        $line->save();
    }

    public function test_imported_statement_metadata_cannot_be_changed_through_eloquent(): void
    {
        Storage::fake('local');
        $fixtures = $this->fixtures();
        $bankAccount = $this->bankAccount($fixtures);
        $csv = implode("\n", [
            'transaction_date,value_date,reference,description,currency_code,amount',
            '2027-01-03,2027-01-03,DEP-003,Original row,USD,15.00',
        ]);
        $file = UploadedFile::fake()->createWithContent('immutable-meta.csv', $csv);
        $import = $fixtures['service']->importCsv($bankAccount, $file, '2027-01-01', '2027-01-31', $fixtures['user'], $this->request());
        $import->record_count = 0;

        $this->expectException(LogicException::class);
        $import->save();
    }
}
