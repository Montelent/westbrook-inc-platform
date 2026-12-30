<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_post_settlement_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('execution_fill_report_id')->constrained('trade_execution_fill_reports')->restrictOnDelete();
            $table->foreignId('settlement_report_id')->constrained('trade_execution_settlement_reports')->restrictOnDelete();
            $table->foreignId('statement_match_id')->unique()->constrained('trade_execution_statement_matches')->restrictOnDelete();
            $table->foreignId('portfolio_id')->constrained('investment_portfolios')->restrictOnDelete();
            $table->foreignId('cash_account_id')->constrained('portfolio_cash_accounts')->restrictOnDelete();
            $table->foreignId('position_snapshot_id')->unique()->constrained('portfolio_position_snapshots')->restrictOnDelete();
            $table->foreignId('cash_balance_snapshot_id')->unique()->constrained('portfolio_cash_balance_snapshots')->restrictOnDelete();
            $table->string('source_reference', 180);
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
        });

        Schema::create('trade_post_settlement_reconciliation_reviews', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('post_settlement_reconciliation_id')->unique()->constrained('trade_post_settlement_reconciliations')->restrictOnDelete();
            $table->string('decision', 16);
            $table->string('note', 1000);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE trade_post_settlement_reconciliation_reviews
    ADD CONSTRAINT westbrook_post_settlement_review_decision CHECK (decision IN ('accepted','quarantined')),
    ADD CONSTRAINT westbrook_post_settlement_review_note CHECK (length(trim(note)) >= 8);

CREATE OR REPLACE FUNCTION westbrook_guard_trade_post_settlement_reconciliation() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Post-settlement reconciliation records are immutable';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trade_post_settlement_reconciliation_guard
BEFORE UPDATE OR DELETE ON trade_post_settlement_reconciliations
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trade_post_settlement_reconciliation();

CREATE OR REPLACE FUNCTION westbrook_guard_trade_post_settlement_reconciliation_review() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Post-settlement reconciliation reviews are immutable';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trade_post_settlement_reconciliation_review_guard
BEFORE UPDATE OR DELETE ON trade_post_settlement_reconciliation_reviews
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trade_post_settlement_reconciliation_review();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_trade_post_settlement_reconciliation_review_guard ON trade_post_settlement_reconciliation_reviews; DROP FUNCTION IF EXISTS westbrook_guard_trade_post_settlement_reconciliation_review(); DROP TRIGGER IF EXISTS westbrook_trade_post_settlement_reconciliation_guard ON trade_post_settlement_reconciliations; DROP FUNCTION IF EXISTS westbrook_guard_trade_post_settlement_reconciliation();');
        }

        Schema::dropIfExists('trade_post_settlement_reconciliation_reviews');
        Schema::dropIfExists('trade_post_settlement_reconciliations');
    }
};
