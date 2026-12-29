<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\LedgerPeriod;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PostgresLedgerGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL-only ledger constraints.');
        }
    }

    public function test_postgres_rejects_overlapping_accounting_periods(): void
    {
        $user = $this->user('period-admin@example.test');
        LedgerPeriod::create([
            'uuid' => (string) Str::uuid(),
            'label' => 'First period',
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-01-31',
            'status' => 'open',
            'opened_by' => $user->id,
        ]);

        $this->expectException(QueryException::class);
        LedgerPeriod::create([
            'uuid' => (string) Str::uuid(),
            'label' => 'Overlapping period',
            'starts_on' => '2027-01-15',
            'ends_on' => '2027-02-15',
            'status' => 'open',
            'opened_by' => $user->id,
        ]);
    }

    public function test_postgres_rejects_changes_to_posted_journals_and_lines(): void
    {
        $maker = $this->user('journal-maker@example.test');
        $reviewer = $this->user('journal-reviewer@example.test');
        $period = LedgerPeriod::create([
            'uuid' => (string) Str::uuid(),
            'label' => 'Journal period',
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-12-31',
            'status' => 'open',
            'opened_by' => $maker->id,
        ]);
        $account = LedgerAccount::create([
            'uuid' => (string) Str::uuid(),
            'code' => 'PG-1000',
            'name' => 'PostgreSQL guard test account',
            'account_type' => 'asset',
            'normal_balance' => 'debit',
            'currency_policy' => 'multi',
            'currency_code' => null,
            'is_control' => false,
            'is_system' => false,
            'status' => 'active',
        ]);
        DB::table('currencies')->insert([
            'code' => 'USD',
            'name' => 'US Dollar',
            'minor_units' => 2,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $journal = JournalEntry::create([
            'uuid' => (string) Str::uuid(),
            'entry_number' => 'PG-'.Str::upper((string) Str::ulid()),
            'description' => 'PostgreSQL immutability guard test',
            'effective_date' => '2027-06-01',
            'period_id' => $period->id,
            'status' => 'draft',
            'idempotency_key' => 'postgres-guard-'.Str::lower((string) Str::ulid()),
            'payload_hash' => hash('sha256', Str::random(32)),
            'created_by' => $maker->id,
        ]);
        $journal->forceFill(['approval_status' => 'approved', 'approved_by' => $reviewer->id])->save();

        foreach ([['debit' => '10.00000000', 'credit' => '0.00000000'], ['debit' => '0.00000000', 'credit' => '10.00000000']] as $index => $amounts) {
            JournalLine::create([
                'uuid' => (string) Str::uuid(),
                'journal_entry_id' => $journal->id,
                'ledger_account_id' => $account->id,
                'line_number' => $index + 1,
                'currency_code' => 'USD',
                ...$amounts,
            ]);
        }

        DB::table('journal_entries')->where('id', $journal->id)->update([
            'status' => 'posted',
            'posted_by' => $reviewer->id,
            'posted_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            DB::transaction(fn () => DB::table('journal_entries')->where('id', $journal->id)->update(['description' => 'Tampered']));
            $this->fail('PostgreSQL must reject updates to posted journal headers.');
        } catch (QueryException) {
            $this->assertDatabaseHas('journal_entries', ['id' => $journal->id, 'description' => 'PostgreSQL immutability guard test']);
        }

        $lineId = $journal->lines()->firstOrFail()->id;
        try {
            DB::transaction(fn () => DB::table('journal_lines')->where('id', $lineId)->update(['description' => 'Tampered']));
            $this->fail('PostgreSQL must reject updates to posted journal lines.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('journal_lines', ['id' => $lineId, 'description' => 'Tampered']);
        }
    }

    private function user(string $email): User
    {
        return User::create([
            'name' => 'PostgreSQL Test User',
            'email' => $email,
            'password' => bcrypt('StrongPassword!234'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }
}
