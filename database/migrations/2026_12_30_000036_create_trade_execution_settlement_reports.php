<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_execution_settlement_reports', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('execution_fill_report_id')->unique()->constrained('trade_execution_fill_reports')->restrictOnDelete();
            $table->string('settlement_reference', 180)->unique();
            $table->string('status', 16);
            $table->date('settlement_date')->nullable();
            $table->string('cash_movement_direction', 8);
            $table->decimal('gross_amount', 38, 12);
            $table->decimal('fee_amount', 38, 12)->default(0);
            $table->decimal('net_cash_amount', 38, 12);
            $table->char('currency_code', 3);
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->string('source_type', 16);
            $table->string('source_reference', 180);
            $table->char('payload_hash', 64);
            $table->foreignId('reported_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
        });

        Schema::create('trade_execution_settlement_reviews', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('settlement_report_id')->constrained('trade_execution_settlement_reports')->restrictOnDelete();
            $table->string('decision', 16);
            $table->string('note', 1000);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
            $table->unique('settlement_report_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE trade_execution_settlement_reports
    ADD CONSTRAINT westbrook_settlement_status CHECK (status IN ('settled','failed')),
    ADD CONSTRAINT westbrook_settlement_direction CHECK (cash_movement_direction IN ('inflow','outflow')),
    ADD CONSTRAINT westbrook_settlement_gross CHECK (gross_amount >= 0),
    ADD CONSTRAINT westbrook_settlement_fee CHECK (fee_amount >= 0),
    ADD CONSTRAINT westbrook_settlement_net CHECK (net_cash_amount >= 0),
    ADD CONSTRAINT westbrook_settlement_source CHECK (source_type IN ('manual','statement')),
    ADD CONSTRAINT westbrook_settlement_hash CHECK (payload_hash ~ '^[a-f0-9]{64}$'),
    ADD CONSTRAINT westbrook_settlement_status_amount CHECK (
        (status = 'settled' AND settlement_date IS NOT NULL AND net_cash_amount >= 0)
        OR (status = 'failed' AND net_cash_amount = 0)
    );

ALTER TABLE trade_execution_settlement_reviews
    ADD CONSTRAINT westbrook_settlement_review_decision CHECK (decision IN ('accepted','quarantined')),
    ADD CONSTRAINT westbrook_settlement_review_note CHECK (length(trim(note)) >= 8);

CREATE OR REPLACE FUNCTION westbrook_guard_trade_execution_settlement_report() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Settlement reports are immutable; record a correction through a separately governed process';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trade_execution_settlement_report_guard
BEFORE UPDATE OR DELETE ON trade_execution_settlement_reports
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trade_execution_settlement_report();

CREATE OR REPLACE FUNCTION westbrook_guard_trade_execution_settlement_review() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Settlement reviews are immutable and retained for audit';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trade_execution_settlement_review_guard
BEFORE UPDATE OR DELETE ON trade_execution_settlement_reviews
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trade_execution_settlement_review();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_trade_execution_settlement_review_guard ON trade_execution_settlement_reviews; DROP FUNCTION IF EXISTS westbrook_guard_trade_execution_settlement_review(); DROP TRIGGER IF EXISTS westbrook_trade_execution_settlement_report_guard ON trade_execution_settlement_reports; DROP FUNCTION IF EXISTS westbrook_guard_trade_execution_settlement_report();');
        }

        Schema::dropIfExists('trade_execution_settlement_reviews');
        Schema::dropIfExists('trade_execution_settlement_reports');
    }
};
