<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Currency;
use App\Models\LedgerAccount;
use App\Models\Reconciliation;
use App\Models\StatementImport;
use App\Models\StatementLine;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PostgresTreasuryGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL-only treasury immutability triggers.');
        }
    }

    public function test_postgres_prevents_mutation_of_imported_statement_records(): void
    {
        $user = User::create([
            'name' => 'Treasury Test User',
            'email' => 'treasury-pg@example.test',
            'password' => bcrypt('StrongPassword!234'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'minor_units' => 2, 'is_active' => true]);
        $ledgerAccount = LedgerAccount::create([
            'uuid' => (string) Str::uuid(),
            'code' => 'PG-BANK-USD',
            'name' => 'PostgreSQL Treasury Test Cash',
            'account_type' => 'asset',
            'normal_balance' => 'debit',
            'currency_policy' => 'single',
            'currency_code' => 'USD',
            'is_control' => false,
            'is_system' => false,
            'status' => 'active',
        ]);
        $bankAccount = BankAccount::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Test Bank Account',
            'institution_name' => 'Test Bank',
            'masked_reference' => '**** 1234',
            'currency_code' => 'USD',
            'ledger_account_id' => $ledgerAccount->id,
            'created_by' => $user->id,
            'status' => 'active',
        ]);
        $import = StatementImport::create([
            'uuid' => (string) Str::uuid(),
            'bank_account_id' => $bankAccount->id,
            'period_start' => '2027-01-01',
            'period_end' => '2027-01-31',
            'original_filename' => 'test.csv',
            'storage_path' => 'treasury/test.csv',
            'file_sha256' => hash('sha256', 'test'),
            'record_count' => 1,
            'status' => 'imported',
            'imported_by' => $user->id,
            'imported_at' => now(),
        ]);
        $line = StatementLine::create([
            'uuid' => (string) Str::uuid(),
            'statement_import_id' => $import->id,
            'line_number' => 2,
            'transaction_date' => '2027-01-03',
            'value_date' => '2027-01-03',
            'external_reference' => 'PG-REF-1',
            'description' => 'Original imported row',
            'currency_code' => 'USD',
            'amount' => '15.00000000',
            'row_hash' => hash('sha256', 'original row'),
            'status' => 'unmatched',
        ]);

        $reconciliation = Reconciliation::create([
            'uuid' => (string) Str::uuid(),
            'bank_account_id' => $bankAccount->id,
            'start_date' => '2027-01-01',
            'end_date' => '2027-01-31',
            'status' => 'draft',
            'prepared_by' => $user->id,
        ]);
        DB::table('statement_lines')->where('id', $line->id)->update(['reconciliation_id' => $reconciliation->id, 'status' => 'excluded', 'matched_by' => $user->id, 'matched_at' => now(), 'exclusion_reason' => 'Documented bank-side exception.']);
        $this->assertDatabaseHas('statement_lines', ['id' => $line->id, 'status' => 'excluded']);

        try {
            DB::transaction(fn () => DB::table('statement_lines')->where('id', $line->id)->update(['description' => 'Tampered']));
            $this->fail('PostgreSQL must reject changes to imported statement lines.');
        } catch (QueryException) {
            $this->assertDatabaseHas('statement_lines', ['id' => $line->id, 'description' => 'Original imported row']);
        }

        DB::table('reconciliations')->where('id', $reconciliation->id)->update(['status' => 'in_review', 'submitted_at' => now()]);
        try {
            DB::transaction(fn () => DB::table('statement_lines')->where('id', $line->id)->update(['status' => 'unmatched']));
            $this->fail('PostgreSQL must lock statement lines after reconciliation submission.');
        } catch (QueryException) {
            $this->assertDatabaseHas('statement_lines', ['id' => $line->id, 'status' => 'excluded']);
        }

        try {
            DB::transaction(fn () => DB::table('statement_imports')->where('id', $import->id)->update(['record_count' => 999]));
            $this->fail('PostgreSQL must reject changes to statement import metadata.');
        } catch (QueryException) {
            $this->assertDatabaseHas('statement_imports', ['id' => $import->id, 'record_count' => 1]);
        }
    }
}
