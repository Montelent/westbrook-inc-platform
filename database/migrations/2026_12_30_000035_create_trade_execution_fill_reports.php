<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_execution_fill_reports', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('trade_order_instruction_id')->constrained('trade_order_instructions')->restrictOnDelete();
            $table->string('venue', 120);
            $table->string('external_execution_reference', 180);
            $table->decimal('executed_quantity', 28, 10);
            $table->decimal('execution_price', 24, 12);
            $table->char('quote_currency_code', 3);
            $table->foreign('quote_currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->decimal('fee_amount', 28, 10)->nullable();
            $table->char('fee_currency_code', 3)->nullable();
            $table->foreign('fee_currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->timestampTz('executed_at');
            $table->date('settlement_date')->nullable();
            $table->string('source_type', 16);
            $table->string('source_reference', 180);
            $table->char('payload_hash', 64);
            $table->foreignId('reported_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['venue', 'external_execution_reference'], 'westbrook_execution_venue_ref_unique');
            $table->index(['trade_order_instruction_id', 'executed_at'], 'westbrook_execution_order_date_idx');
        });

        Schema::create('trade_execution_fill_reviews', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('execution_fill_report_id')->constrained('trade_execution_fill_reports')->restrictOnDelete();
            $table->string('decision', 16);
            $table->string('note', 1000);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
            $table->unique('execution_fill_report_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE trade_execution_fill_reports
    ADD CONSTRAINT westbrook_execution_quantity CHECK (executed_quantity > 0),
    ADD CONSTRAINT westbrook_execution_price CHECK (execution_price > 0),
    ADD CONSTRAINT westbrook_execution_fee CHECK (fee_amount IS NULL OR fee_amount >= 0),
    ADD CONSTRAINT westbrook_execution_fee_currency CHECK (
        (fee_amount IS NULL AND fee_currency_code IS NULL)
        OR (fee_amount IS NOT NULL AND fee_currency_code IS NOT NULL)
    ),
    ADD CONSTRAINT westbrook_execution_source CHECK (source_type IN ('manual','statement')),
    ADD CONSTRAINT westbrook_execution_hash CHECK (payload_hash ~ '^[a-f0-9]{64}$');

ALTER TABLE trade_execution_fill_reviews
    ADD CONSTRAINT westbrook_execution_review_decision CHECK (decision IN ('accepted','quarantined')),
    ADD CONSTRAINT westbrook_execution_review_note CHECK (length(trim(note)) >= 8);

CREATE OR REPLACE FUNCTION westbrook_guard_trade_execution_fill_report() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Execution fill reports are immutable; record a correction as a separate report';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trade_execution_fill_report_guard
BEFORE UPDATE OR DELETE ON trade_execution_fill_reports
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trade_execution_fill_report();

CREATE OR REPLACE FUNCTION westbrook_guard_trade_execution_fill_review() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Execution fill reviews are immutable and retained for audit';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trade_execution_fill_review_guard
BEFORE UPDATE OR DELETE ON trade_execution_fill_reviews
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trade_execution_fill_review();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_trade_execution_fill_review_guard ON trade_execution_fill_reviews; DROP FUNCTION IF EXISTS westbrook_guard_trade_execution_fill_review(); DROP TRIGGER IF EXISTS westbrook_trade_execution_fill_report_guard ON trade_execution_fill_reports; DROP FUNCTION IF EXISTS westbrook_guard_trade_execution_fill_report();');
        }

        Schema::dropIfExists('trade_execution_fill_reviews');
        Schema::dropIfExists('trade_execution_fill_reports');
    }
};
