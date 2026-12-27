<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireTwoFactorForPrivilegedUsers;
use App\Models\CompanyFinancialItem;
use App\Models\Currency;
use App\Models\LedgerAccount;
use App\Models\LedgerPeriod;
use App\Models\Role;
use App\Models\User;
use App\Services\CompanyFinancialItemService;
use App\Services\JournalPostingService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CompanyFinancialItemTest extends TestCase
{
    use RefreshDatabase;

    private function fixtures(): array
    {
        $this->seed(RolePermissionSeeder::class);
        $maker = $this->user('company-maker@example.test');
        $reviewer = $this->user('company-reviewer@example.test');
        $poster = $this->user('company-poster@example.test');
        $superAdmin = Role::where('slug', 'super-admin')->firstOrFail();
        foreach ([$maker, $reviewer, $poster] as $user) {
            $user->roles()->attach($superAdmin);
        }
        Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'minor_units' => 2, 'is_active' => true]);
        $period = LedgerPeriod::create([
            'uuid' => (string) Str::uuid(), 'label' => 'Company test period',
            'starts_on' => now()->startOfMonth()->toDateString(), 'ends_on' => now()->endOfMonth()->toDateString(),
            'status' => 'open', 'opened_by' => $maker->id,
        ]);
        $income = $this->account('4000-COMPANY-REVENUE', 'Company revenue', 'income');
        $receivable = $this->account('1200-COMPANY-RECEIVABLE', 'Company receivable', 'asset');
        $expense = $this->account('6000-COMPANY-EXPENSE', 'Company expense', 'expense');
        $payable = $this->account('2100-COMPANY-PAYABLE', 'Company payable', 'liability');

        return compact('maker', 'reviewer', 'poster', 'period', 'income', 'receivable', 'expense', 'payable');
    }

    private function user(string $email): User
    {
        return User::create([
            'name' => 'Test User', 'email' => $email, 'password' => Hash::make('StrongPassword!234'),
            'status' => 'active', 'email_verified_at' => now(),
        ]);
    }

    private function account(string $code, string $name, string $type): LedgerAccount
    {
        return LedgerAccount::create([
            'uuid' => (string) Str::uuid(), 'code' => $code, 'name' => $name, 'account_type' => $type,
            'normal_balance' => in_array($type, ['asset', 'expense'], true) ? 'debit' : 'credit',
            'currency_policy' => 'multi', 'currency_code' => null, 'is_control' => false,
            'is_system' => false, 'status' => 'active',
        ]);
    }

    private function request(): Request
    {
        return Request::create('/finance/company-items', 'POST', [], [], [], ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'PHPUnit']);
    }

    private function payload(array $f, string $type = 'revenue'): array
    {
        return [
            'item_type' => $type, 'category' => $type === 'revenue' ? 'management_fee' : 'professional_services',
            'description' => 'Contractually approved company service',
            'effective_date' => now()->toDateString(), 'period_id' => $f['period']->id,
            'currency_code' => 'USD', 'amount' => '125.50000000',
            'primary_account_id' => $type === 'revenue' ? $f['income']->id : $f['expense']->id,
            'counter_account_id' => $type === 'revenue' ? $f['receivable']->id : $f['payable']->id,
            'source_reference' => 'AGREEMENT-TEST-01', 'idempotency_key' => 'company-item-key-'.($type === 'revenue' ? 'revenue' : 'expense').'-001',
        ];
    }

    public function test_company_revenue_requires_independent_approval_and_creates_only_a_draft_journal(): void
    {
        $f = $this->fixtures();
        $service = app(CompanyFinancialItemService::class);
        $item = $service->create($this->payload($f), $f['maker'], $this->request());
        $this->assertSame('draft', $item->status);

        $service->submit($item->uuid, $f['maker'], $this->request());
        $approved = $service->review($item->uuid, 'approve', 'Contract and supporting evidence reviewed.', $f['reviewer'], $this->request());
        $this->assertSame('approved', $approved->status);
        $this->assertSame($f['reviewer']->id, $approved->reviewed_by);

        $journal = $service->createJournal($item->uuid, $f['poster'], $this->request(), app(JournalPostingService::class));
        $this->assertSame('draft', $journal->status);
        $this->assertSame($journal->id, $item->fresh()->journal_entry_id);
        $this->assertSame('approved', $item->fresh()->status);
        $this->assertEquals('125.5', (string) $journal->lines()->where('debit', '>', 0)->value('debit'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'finance.company_item.approved']);
    }

    public function test_company_expense_uses_expense_and_payable_accounts(): void
    {
        $f = $this->fixtures();
        $item = app(CompanyFinancialItemService::class)->create($this->payload($f, 'expense'), $f['maker'], $this->request());
        $this->assertSame('expense', $item->item_type);
        $this->assertSame($f['expense']->id, $item->primary_account_id);
        $this->assertSame($f['payable']->id, $item->counter_account_id);
    }

    public function test_maker_cannot_approve_their_own_company_item(): void
    {
        $f = $this->fixtures();
        $service = app(CompanyFinancialItemService::class);
        $item = $service->create($this->payload($f), $f['maker'], $this->request());
        $service->submit($item->uuid, $f['maker'], $this->request());

        $this->expectException(HttpException::class);
        $service->review($item->uuid, 'approve', 'Self-approval should be blocked.', $f['maker'], $this->request());
    }

    public function test_company_item_idempotency_rejects_a_different_payload(): void
    {
        $f = $this->fixtures();
        $service = app(CompanyFinancialItemService::class);
        $payload = $this->payload($f);
        $first = $service->create($payload, $f['maker'], $this->request());
        $again = $service->create($payload, $f['maker'], $this->request());
        $this->assertSame($first->id, $again->id);
        $payload['amount'] = '126.00';

        $this->expectException(HttpException::class);
        $service->create($payload, $f['maker'], $this->request());
    }

    public function test_revenue_cannot_be_recorded_against_an_expense_account(): void
    {
        $f = $this->fixtures();
        $payload = $this->payload($f);
        $payload['primary_account_id'] = $f['expense']->id;

        $this->expectException(HttpException::class);
        app(CompanyFinancialItemService::class)->create($payload, $f['maker'], $this->request());
    }

    public function test_approved_item_cannot_be_marked_posted_until_its_journal_is_posted(): void
    {
        $f = $this->fixtures();
        $service = app(CompanyFinancialItemService::class);
        $item = $service->create($this->payload($f), $f['maker'], $this->request());
        $service->submit($item->uuid, $f['maker'], $this->request());
        $service->review($item->uuid, 'approve', 'Independent approval recorded.', $f['reviewer'], $this->request());
        $service->createJournal($item->uuid, $f['poster'], $this->request(), app(JournalPostingService::class));

        $this->expectException(HttpException::class);
        $service->markPosted($item->uuid, $f['poster'], $this->request());
    }

    public function test_approved_company_item_financial_fields_are_immutable(): void
    {
        $f = $this->fixtures();
        $service = app(CompanyFinancialItemService::class);
        $item = $service->create($this->payload($f), $f['maker'], $this->request());
        $service->submit($item->uuid, $f['maker'], $this->request());
        $approved = $service->review($item->uuid, 'approve', 'Independent approval recorded.', $f['reviewer'], $this->request());
        $approved->description = 'Tampered after approval';

        $this->expectException(\LogicException::class);
        $approved->save();
    }

    public function test_finance_role_does_not_receive_company_ledger_posting_authority(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $financeRole = Role::where('slug', 'finance')->firstOrFail();
        $permissions = $financeRole->permissions()->pluck('slug')->all();

        $this->assertContains('finance.company_items.read', $permissions);
        $this->assertContains('finance.company_items.approve', $permissions);
        $this->assertNotContains('finance.company_items.post', $permissions);
    }

    public function test_maker_can_attach_private_evidence_to_their_own_draft(): void
    {
        Storage::fake('local');
        $f = $this->fixtures();
        $service = app(CompanyFinancialItemService::class);
        $item = $service->create($this->payload($f), $f['maker'], $this->request());
        $file = UploadedFile::fake()->createWithContent('signed-agreement.pdf', "%PDF-1.4\n");

        $evidence = $service->uploadEvidence($item->uuid, $file, $f['maker'], $this->request());

        $this->assertSame('local', $evidence->disk);
        $this->assertSame($item->id, $evidence->company_financial_item_id);
        Storage::disk('local')->assertExists($evidence->storage_path);
        $this->assertDatabaseHas('audit_logs', ['event' => 'finance.company_item.evidence_uploaded']);
    }

    public function test_evidence_cannot_be_added_after_a_company_item_is_submitted(): void
    {
        Storage::fake('local');
        $f = $this->fixtures();
        $service = app(CompanyFinancialItemService::class);
        $item = $service->create($this->payload($f), $f['maker'], $this->request());
        $service->submit($item->uuid, $f['maker'], $this->request());

        $this->expectException(HttpException::class);
        $service->uploadEvidence($item->uuid, UploadedFile::fake()->createWithContent('signed-agreement.pdf', "%PDF-1.4\n"), $f['maker'], $this->request());
    }

    public function test_maker_can_cancel_an_unposted_draft_with_a_reason_and_audit(): void
    {
        $f = $this->fixtures();
        $service = app(CompanyFinancialItemService::class);
        $item = $service->create($this->payload($f), $f['maker'], $this->request());

        $cancelled = $service->cancel($item->uuid, 'Duplicate source document entered.', $f['maker'], $this->request());

        $this->assertSame('cancelled', $cancelled->status);
        $this->assertSame($f['maker']->id, $cancelled->cancelled_by);
        $this->assertSame('Duplicate source document entered.', $cancelled->cancellation_reason);
        $this->assertDatabaseHas('audit_logs', ['event' => 'finance.company_item.cancelled']);
        $this->expectException(\LogicException::class);
        $cancelled->description = 'Changed after cancellation';
        $cancelled->save();
    }

    public function test_finance_role_has_evidence_permissions_but_not_company_ledger_posting_permission(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $financeRole = Role::where('slug', 'finance')->firstOrFail();
        $permissions = $financeRole->permissions()->pluck('slug')->all();

        $this->assertContains('finance.company_items.evidence.upload', $permissions);
        $this->assertContains('finance.company_items.evidence.read', $permissions);
        $this->assertContains('finance.company_items.cancel', $permissions);
        $this->assertNotContains('finance.company_items.post', $permissions);
    }

    public function test_posted_company_item_is_immutable_at_model_level(): void
    {
        $item = new CompanyFinancialItem(['status' => 'posted']);
        $item->exists = true;
        $item->syncOriginal();
        $item->description = 'Changed after posting';

        $this->expectException(\LogicException::class);
        $item->save();
    }

    public function test_finance_register_report_groups_source_amounts_by_type_currency_period_and_status(): void
    {
        $f = $this->fixtures();
        $service = app(CompanyFinancialItemService::class);
        $service->create($this->payload($f, 'revenue'), $f['maker'], $this->request());
        $service->create($this->payload($f, 'expense'), $f['maker'], $this->request());

        $this->withoutMiddleware(RequireTwoFactorForPrivilegedUsers::class);
        $this->actingAs($f['maker'])
            ->get('/finance')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('companyItemReport', 2)
                ->where('companyItemReport.0.currency_code', 'USD')
                ->where('companyItemReport.0.period_label', $f['period']->label)
                ->where('companyItemReport.0.status', 'draft')
                ->where('companyItemReport.0.item_count', 1)
                ->where('companyItemReport.0.total_amount', fn ($value) => preg_match('/^125\\.5(?:0*)?$/', (string) $value) === 1)
            );
    }

    public function test_maker_can_create_a_linked_revision_of_their_rejected_company_item(): void
    {
        $f = $this->fixtures();
        $service = app(CompanyFinancialItemService::class);
        $original = $service->create($this->payload($f), $f['maker'], $this->request());
        $service->submit($original->uuid, $f['maker'], $this->request());
        $rejected = $service->review($original->uuid, 'reject', 'Please correct the contractual amount.', $f['reviewer'], $this->request());

        $revisionPayload = $this->payload($f);
        $revisionPayload['amount'] = '130.75000000';
        $revisionPayload['description'] = 'Corrected contractual service entitlement';
        $revisionPayload['idempotency_key'] = 'company-item-revision-000001';
        $revisionPayload['revision_of_uuid'] = $rejected->uuid;

        $revision = $service->create($revisionPayload, $f['maker'], $this->request());

        $this->assertSame('draft', $revision->status);
        $this->assertSame($rejected->id, $revision->revision_of_id);
        $this->assertSame('130.75000000', (string) $revision->amount);
        $this->assertSame('rejected', $rejected->fresh()->status);
        $this->assertSame('125.50000000', (string) $rejected->fresh()->amount);
        $this->assertSame($revision->id, $rejected->fresh()->revision->id);
    }

    public function test_only_the_original_maker_can_create_a_revision_of_a_rejected_item(): void
    {
        $f = $this->fixtures();
        $service = app(CompanyFinancialItemService::class);
        $original = $service->create($this->payload($f), $f['maker'], $this->request());
        $service->submit($original->uuid, $f['maker'], $this->request());
        $service->review($original->uuid, 'reject', 'Please correct the contractual amount.', $f['reviewer'], $this->request());

        $payload = $this->payload($f);
        $payload['idempotency_key'] = 'company-item-revision-000002';
        $payload['revision_of_uuid'] = $original->uuid;

        $this->expectException(HttpException::class);
        $service->create($payload, $f['reviewer'], $this->request());
    }
}
