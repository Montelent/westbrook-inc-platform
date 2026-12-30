<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_execution_statement_matches', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('execution_fill_report_id')->constrained('trade_execution_fill_reports')->restrictOnDelete();
            $table->foreignId('settlement_report_id')->constrained('trade_execution_settlement_reports')->restrictOnDelete();
            $table->string('source_institution', 180);
            $table->string('masked_account_reference', 64);
            $table->string('statement_reference', 180);
            $table->string('statement_line_reference', 180);
            $table->string('venue', 120);
            $table->string('external_execution_reference', 180);
            $table->string('side', 8);
            $table->string('instrument_symbol', 48);
            $table->timestampTz('executed_at');
            $table->decimal('executed_quantity', 28, 10);
            $table->decimal('execution_price', 24, 12);
            $table->char('currency_code', 3);
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->decimal('gross_amount', 38, 12);
            $table->decimal('fee_amount', 38, 12)->default(0);
            $table->decimal('net_cash_amount', 38, 12);
            $table->string('settlement_status', 16);
            $table->date('settlement_date')->nullable();
            $table->string('match_status', 12);
            $table->jsonb('mismatch_reasons');
            $table->char('payload_hash', 64);
            $table->foreignId('reported_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['statement_reference', 'statement_line_reference'], 'westbrook_trade_statement_line_unique');
            $table->index(['execution_fill_report_id', 'match_status']);
        });

        Schema::create('trade_execution_statement_match_reviews', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('statement_match_id')->constrained('trade_execution_statement_matches')->restrictOnDelete();
            $table->string('decision', 16);
            $table->string('note', 1000);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
            $table->unique('statement_match_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE trade_execution_statement_matches
    ADD CONSTRAINT westbrook_trade_statement_masked_ref CHECK (masked_account_reference ~ '^[*Xx0-9A-Za-z-]{3,64}$' AND masked_account_reference ~ '[*Xx]'),
    ADD CONSTRAINT westbrook_trade_statement_side CHECK (side IN ('buy','sell')),
    ADD CONSTRAINT westbrook_trade_statement_quantity CHECK (executed_quantity > 0),
    ADD CONSTRAINT westbrook_trade_statement_price CHECK (execution_price > 0),
    ADD CONSTRAINT westbrook_trade_statement_gross CHECK (gross_amount > 0),
    ADD CONSTRAINT westbrook_trade_statement_fee CHECK (fee_amount >= 0),
    ADD CONSTRAINT westbrook_trade_statement_net CHECK (net_cash_amount >= 0),
    ADD CONSTRAINT westbrook_trade_statement_settlement_status CHECK (settlement_status IN ('settled','failed')),
    ADD CONSTRAINT westbrook_trade_statement_match_status CHECK (match_status IN ('matched','mismatch')),
    ADD CONSTRAINT westbrook_trade_statement_mismatches CHECK (jsonb_typeof(mismatch_reasons) = 'array'),
    ADD CONSTRAINT westbrook_trade_statement_hash CHECK (payload_hash ~ '^[a-f0-9]{64}$');

ALTER TABLE trade_execution_statement_match_reviews
    ADD CONSTRAINT westbrook_trade_statement_review_decision CHECK (decision IN ('accepted','quarantined')),
    ADD CONSTRAINT westbrook_trade_statement_review_note CHECK (length(trim(note)) >= 8);

CREATE OR REPLACE FUNCTION westbrook_guard_trade_execution_statement_match() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Statement reconciliation records are immutable';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trade_execution_statement_match_guard
BEFORE UPDATE OR DELETE ON trade_execution_statement_matches
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trade_execution_statement_match();

CREATE OR REPLACE FUNCTION westbrook_guard_trade_execution_statement_match_review() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Statement reconciliation reviews are immutable';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trade_execution_statement_match_review_guard
BEFORE UPDATE OR DELETE ON trade_execution_statement_match_reviews
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trade_execution_statement_match_review();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_trade_execution_statement_match_review_guard ON trade_execution_statement_match_reviews; DROP FUNCTION IF EXISTS westbrook_guard_trade_execution_statement_match_review(); DROP TRIGGER IF EXISTS westbrook_trade_execution_statement_match_guard ON trade_execution_statement_matches; DROP FUNCTION IF EXISTS westbrook_guard_trade_execution_statement_match();');
        }

        Schema::dropIfExists('trade_execution_statement_match_reviews');
        Schema::dropIfExists('trade_execution_statement_matches');
    }
};
