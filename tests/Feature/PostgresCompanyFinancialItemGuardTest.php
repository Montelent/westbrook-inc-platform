<?php

namespace Tests\Feature;

use App\Models\CompanyFinancialItem;
use App\Models\Currency;
use App\Models\LedgerAccount;
use App\Models\LedgerPeriod;
use App\Models\Role;
use App\Models\User;
use App\Services\CompanyFinancialItemService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PostgresCompanyFinancialItemGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL-only company financial item guards.');
        }
    }

    public function test_postgres_prevents_mutation_of_approved_and_posted_company_items(): void
    {
        Storage::fake('local');
        $this->seed(RolePermissionSeeder::class);
        $maker = $this->user('company-pg-maker@example.test');
        $reviewer = $this->user('company-pg-reviewer@example.test');
        $superAdmin = Role::where('slug', 'super-admin')->firstOrFail();
        $maker->roles()->attach($superAdmin);
        $reviewer->roles()->attach($superAdmin);
        Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'minor_units' => 2, 'is_active' => true]);
        $period = LedgerPeriod::create([
            'uuid' => (string) Str::uuid(), 'label' => 'PG company period',
            'starts_on' => now()->startOfMonth()->toDateString(), 'ends_on' => now()->endOfMonth()->toDateString(),
            'status' => 'open', 'opened_by' => $maker->id,
        ]);
        $income = $this->account('PG-REV', 'PG revenue', 'income');
        $receivable = $this->account('PG-AR', 'PG receivable', 'asset');
        $service = app(CompanyFinancialItemService::class);
        $request = Request::create('/finance/company-items', 'POST', [], [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $item = $service->create([
            'item_type' => 'revenue', 'category' => 'service_fee', 'description' => 'Approved service entitlement',
            'effective_date' => now()->toDateString(), 'period_id' => $period->id, 'currency_code' => 'USD',
            'amount' => '75.00000000', 'primary_account_id' => $income->id, 'counter_account_id' => $receivable->id,
            'idempotency_key' => 'pg-company-item-key-0001',
        ], $maker, $request);
        $evidence = $service->uploadEvidence($item->uuid, UploadedFile::fake()->create('agreement.pdf', 20, 'application/pdf'), $maker, $request);
        $service->submit($item->uuid, $maker, $request);
        $approved = $service->review($item->uuid, 'approve', 'Independent PostgreSQL review.', $reviewer, $request);

        try {
            DB::transaction(fn () => DB::table('company_financial_items')->where('id', $approved->id)->update(['description' => 'Tampered after approval']));
            $this->fail('PostgreSQL must reject financial field changes after approval.');
        } catch (QueryException) {
            $this->assertDatabaseHas('company_financial_items', ['id' => $approved->id, 'description' => 'Approved service entitlement']);
        }

        try {
            DB::table('company_financial_item_evidence')->where('id', $evidence->id)->update(['original_filename' => 'tampered.pdf']);
            $this->fail('PostgreSQL must reject evidence metadata mutation.');
        } catch (QueryException) {
            $this->assertDatabaseHas('company_financial_item_evidence', ['id' => $evidence->id, 'original_filename' => 'agreement.pdf']);
        }

        $cancelCandidate = $service->create([
            'item_type' => 'revenue', 'category' => 'service_fee', 'description' => 'Unposted item for cancellation',
            'effective_date' => now()->toDateString(), 'period_id' => $period->id, 'currency_code' => 'USD',
            'amount' => '10.00000000', 'primary_account_id' => $income->id, 'counter_account_id' => $receivable->id,
            'idempotency_key' => 'pg-company-item-key-0003',
        ], $maker, $request);
        $cancelled = $service->cancel($cancelCandidate->uuid, 'Duplicate record from source.', $maker, $request);
        try {
            DB::table('company_financial_items')->where('id', $cancelled->id)->update(['description' => 'Tampered cancellation']);
            $this->fail('PostgreSQL must reject mutation of cancelled company financial items.');
        } catch (QueryException) {
            $this->assertDatabaseHas('company_financial_items', ['id' => $cancelled->id, 'description' => 'Unposted item for cancellation']);
        }

        $posted = CompanyFinancialItem::create([
            'uuid' => (string) Str::uuid(), 'item_type' => 'expense', 'category' => 'test',
            'description' => 'Posted company expense', 'effective_date' => now()->toDateString(),
            'period_id' => $period->id, 'currency_code' => 'USD', 'amount' => '12.00000000',
            'primary_account_id' => $income->id, 'counter_account_id' => $receivable->id,
            'status' => 'posted', 'idempotency_key' => 'pg-company-item-key-0002',
            'payload_hash' => hash('sha256', 'posted'), 'created_by' => $maker->id,
        ]);
        try {
            DB::transaction(fn () => DB::table('company_financial_items')->where('id', $posted->id)->update(['amount' => '99.00000000']));
            $this->fail('PostgreSQL must reject changes to posted company financial items.');
        } catch (QueryException) {
            $this->assertDatabaseHas('company_financial_items', ['id' => $posted->id, 'amount' => '12.00000000']);
        }
    }

    private function user(string $email): User
    {
        return User::create([
            'name' => 'PostgreSQL Company Test', 'email' => $email,
            'password' => Hash::make('StrongPassword!234'), 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }

    private function account(string $code, string $name, string $type): LedgerAccount
    {
        return LedgerAccount::create([
            'uuid' => (string) Str::uuid(), 'code' => $code, 'name' => $name, 'account_type' => $type,
            'normal_balance' => $type === 'asset' ? 'debit' : 'credit', 'currency_policy' => 'multi',
            'currency_code' => null, 'is_control' => false, 'is_system' => false, 'status' => 'active',
        ]);
    }
}
