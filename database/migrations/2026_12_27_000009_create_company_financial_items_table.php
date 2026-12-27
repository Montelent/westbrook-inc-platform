<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_financial_items', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('item_type', 12);
            $table->string('category', 80);
            $table->string('description', 500);
            $table->date('effective_date');
            $table->foreignId('period_id')->constrained('ledger_periods')->restrictOnDelete();
            $table->char('currency_code', 3);
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->decimal('amount', 24, 8);
            $table->foreignId('primary_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->foreignId('counter_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->string('source_reference', 120)->nullable();
            $table->string('status', 16)->default('draft');
            $table->string('idempotency_key', 100)->unique();
            $table->char('payload_hash', 64);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->foreignId('journal_entry_id')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->index(['item_type', 'status', 'effective_date']);
            $table->index(['period_id', 'currency_code']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE company_financial_items
    ADD CONSTRAINT westbrook_company_item_type CHECK (item_type IN ('revenue', 'expense')),
    ADD CONSTRAINT westbrook_company_item_status CHECK (status IN ('draft', 'in_review', 'rejected', 'approved', 'posted', 'cancelled')),
    ADD CONSTRAINT westbrook_company_item_amount CHECK (amount > 0),
    ADD CONSTRAINT westbrook_company_item_distinct_accounts CHECK (primary_account_id <> counter_account_id);
CREATE OR REPLACE FUNCTION westbrook_guard_company_financial_item() RETURNS trigger AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN
        IF OLD.status IN ('posted', 'approved') THEN RAISE EXCEPTION 'Approved or posted company financial items cannot be deleted'; END IF;
        RETURN OLD;
    END IF;
    IF OLD.status = 'posted' THEN RAISE EXCEPTION 'Posted company financial items are immutable'; END IF;
    IF OLD.status = 'approved' AND NOT (
        (NEW.status = 'approved' AND OLD.journal_entry_id IS NULL AND NEW.journal_entry_id IS NOT NULL
            AND (to_jsonb(NEW) - ARRAY['journal_entry_id', 'updated_at']) = (to_jsonb(OLD) - ARRAY['journal_entry_id', 'updated_at']))
        OR (NEW.status = 'posted' AND OLD.journal_entry_id IS NOT NULL AND NEW.journal_entry_id IS NOT DISTINCT FROM OLD.journal_entry_id
            AND (to_jsonb(NEW) - ARRAY['status', 'updated_at']) = (to_jsonb(OLD) - ARRAY['status', 'updated_at']))
    ) THEN
        RAISE EXCEPTION 'Approved company financial items may only attach one journal or confirm posting without changing financial data';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER westbrook_company_financial_item_guard
BEFORE UPDATE OR DELETE ON company_financial_items
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_company_financial_item();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_company_financial_item_guard ON company_financial_items; DROP FUNCTION IF EXISTS westbrook_guard_company_financial_item();');
        }
        Schema::dropIfExists('company_financial_items');
    }
};
