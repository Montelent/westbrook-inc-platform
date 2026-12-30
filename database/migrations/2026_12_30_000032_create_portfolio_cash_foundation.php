<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portfolio_cash_accounts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('portfolio_id')->constrained('investment_portfolios')->restrictOnDelete();
            $table->char('currency_code', 3);
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->string('custodian_name', 180);
            $table->string('account_reference_masked', 64);
            $table->string('account_type', 16);
            $table->string('status', 16)->default('active');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['portfolio_id', 'currency_code', 'status']);
        });

        Schema::create('portfolio_cash_balance_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('cash_account_id')->constrained('portfolio_cash_accounts')->restrictOnDelete();
            $table->timestampTz('as_of_at');
            $table->decimal('ledger_balance', 28, 10);
            $table->decimal('available_balance', 28, 10);
            $table->string('source_type', 16);
            $table->string('source_reference', 180);
            $table->char('payload_hash', 64);
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('received_at');
            $table->timestampsTz();
            $table->unique(['cash_account_id', 'as_of_at', 'source_reference'], 'westbrook_cash_snapshot_source_unique');
            $table->index(['cash_account_id', 'as_of_at']);
        });

        Schema::create('portfolio_cash_balance_reviews', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('cash_balance_snapshot_id')->constrained('portfolio_cash_balance_snapshots')->restrictOnDelete();
            $table->string('decision', 16);
            $table->string('note', 1000);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
            $table->unique('cash_balance_snapshot_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE portfolio_cash_accounts
    ADD CONSTRAINT westbrook_cash_account_type CHECK (account_type IN ('operating','settlement','reserve')),
    ADD CONSTRAINT westbrook_cash_account_status CHECK (status IN ('active','inactive')),
    ADD CONSTRAINT westbrook_cash_account_masked_ref CHECK (account_reference_masked ~ '^[*Xx0-9A-Za-z-]{3,64}

ALTER TABLE portfolio_cash_balance_snapshots
    ADD CONSTRAINT westbrook_cash_available_balance CHECK (available_balance >= 0),
    ADD CONSTRAINT westbrook_cash_source_type CHECK (source_type IN ('manual','provider','statement')),
    ADD CONSTRAINT westbrook_cash_payload_hash CHECK (payload_hash ~ '^[a-f0-9]{64}$');

ALTER TABLE portfolio_cash_balance_reviews
    ADD CONSTRAINT westbrook_cash_review_decision CHECK (decision IN ('accepted','quarantined')),
    ADD CONSTRAINT westbrook_cash_review_note CHECK (length(trim(note)) >= 8);

CREATE OR REPLACE FUNCTION westbrook_guard_portfolio_cash_snapshot() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Portfolio cash balance snapshots are immutable; record a corrected source snapshot instead';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_portfolio_cash_snapshot_guard
BEFORE UPDATE OR DELETE ON portfolio_cash_balance_snapshots
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_portfolio_cash_snapshot();

CREATE OR REPLACE FUNCTION westbrook_guard_portfolio_cash_review() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Portfolio cash balance reviews are immutable and retained for audit';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_portfolio_cash_review_guard
BEFORE UPDATE OR DELETE ON portfolio_cash_balance_reviews
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_portfolio_cash_review();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_portfolio_cash_review_guard ON portfolio_cash_balance_reviews; DROP FUNCTION IF EXISTS westbrook_guard_portfolio_cash_review(); DROP TRIGGER IF EXISTS westbrook_portfolio_cash_snapshot_guard ON portfolio_cash_balance_snapshots; DROP FUNCTION IF EXISTS westbrook_guard_portfolio_cash_snapshot();');
        }

        Schema::dropIfExists('portfolio_cash_balance_reviews');
        Schema::dropIfExists('portfolio_cash_balance_snapshots');
        Schema::dropIfExists('portfolio_cash_accounts');
    }
};
 AND account_reference_masked ~ '[*Xx]');

ALTER TABLE portfolio_cash_balance_snapshots
    ADD CONSTRAINT westbrook_cash_available_balance CHECK (available_balance >= 0),
    ADD CONSTRAINT westbrook_cash_source_type CHECK (source_type IN ('manual','provider','statement')),
    ADD CONSTRAINT westbrook_cash_payload_hash CHECK (payload_hash ~ '^[a-f0-9]{64}$');

ALTER TABLE portfolio_cash_balance_reviews
    ADD CONSTRAINT westbrook_cash_review_decision CHECK (decision IN ('accepted','quarantined')),
    ADD CONSTRAINT westbrook_cash_review_note CHECK (length(trim(note)) >= 8);

CREATE OR REPLACE FUNCTION westbrook_guard_portfolio_cash_snapshot() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Portfolio cash balance snapshots are immutable; record a corrected source snapshot instead';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_portfolio_cash_snapshot_guard
BEFORE UPDATE OR DELETE ON portfolio_cash_balance_snapshots
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_portfolio_cash_snapshot();

CREATE OR REPLACE FUNCTION westbrook_guard_portfolio_cash_review() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Portfolio cash balance reviews are immutable and retained for audit';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_portfolio_cash_review_guard
BEFORE UPDATE OR DELETE ON portfolio_cash_balance_reviews
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_portfolio_cash_review();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_portfolio_cash_review_guard ON portfolio_cash_balance_reviews; DROP FUNCTION IF EXISTS westbrook_guard_portfolio_cash_review(); DROP TRIGGER IF EXISTS westbrook_portfolio_cash_snapshot_guard ON portfolio_cash_balance_snapshots; DROP FUNCTION IF EXISTS westbrook_guard_portfolio_cash_snapshot();');
        }

        Schema::dropIfExists('portfolio_cash_balance_reviews');
        Schema::dropIfExists('portfolio_cash_balance_snapshots');
        Schema::dropIfExists('portfolio_cash_accounts');
    }
};
