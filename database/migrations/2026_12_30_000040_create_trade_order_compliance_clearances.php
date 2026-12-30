<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_order_compliance_clearances', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('trade_order_instruction_id')->constrained('trade_order_instructions')->restrictOnDelete();
            $table->string('screening_type', 32);
            $table->string('decision', 12);
            $table->string('source_type', 16);
            $table->string('source_reference', 180);
            $table->string('findings_summary', 1000);
            $table->char('payload_hash', 64);
            $table->timestampTz('valid_until')->nullable();
            $table->foreignId('assessed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('assessed_at');
            $table->timestampsTz();
            $table->index(['trade_order_instruction_id', 'screening_type', 'assessed_at'], 'westbrook_trade_compliance_order_type_idx');
        });

        Schema::create('trade_order_compliance_clearance_reviews', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('compliance_clearance_id')->constrained('trade_order_compliance_clearances')->restrictOnDelete();
            $table->string('decision', 16);
            $table->string('note', 1000);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
            $table->unique('compliance_clearance_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE trade_order_compliance_clearances
    ADD CONSTRAINT westbrook_trade_compliance_type CHECK (screening_type IN ('sanctions','restricted_instrument','insider_restriction','market_abuse')),
    ADD CONSTRAINT westbrook_trade_compliance_decision CHECK (decision IN ('clear','hold','escalate')),
    ADD CONSTRAINT westbrook_trade_compliance_source CHECK (source_type IN ('manual','approved_list','provider_report')),
    ADD CONSTRAINT westbrook_trade_compliance_hash CHECK (payload_hash ~ '^[a-f0-9]{64}$'),
    ADD CONSTRAINT westbrook_trade_compliance_clear_expiry CHECK (decision <> 'clear' OR valid_until IS NOT NULL);

ALTER TABLE trade_order_compliance_clearance_reviews
    ADD CONSTRAINT westbrook_trade_compliance_review_decision CHECK (decision IN ('accepted','quarantined')),
    ADD CONSTRAINT westbrook_trade_compliance_review_note CHECK (length(trim(note)) >= 8);

CREATE OR REPLACE FUNCTION westbrook_guard_trade_order_compliance_clearance() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Trade compliance clearance evidence is immutable';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trade_order_compliance_clearance_guard
BEFORE UPDATE OR DELETE ON trade_order_compliance_clearances
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trade_order_compliance_clearance();

CREATE OR REPLACE FUNCTION westbrook_guard_trade_order_compliance_clearance_review() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Trade compliance clearance reviews are immutable';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trade_order_compliance_clearance_review_guard
BEFORE UPDATE OR DELETE ON trade_order_compliance_clearance_reviews
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trade_order_compliance_clearance_review();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_trade_order_compliance_clearance_review_guard ON trade_order_compliance_clearance_reviews; DROP FUNCTION IF EXISTS westbrook_guard_trade_order_compliance_clearance_review(); DROP TRIGGER IF EXISTS westbrook_trade_order_compliance_clearance_guard ON trade_order_compliance_clearances; DROP FUNCTION IF EXISTS westbrook_guard_trade_order_compliance_clearance();');
        }

        Schema::dropIfExists('trade_order_compliance_clearance_reviews');
        Schema::dropIfExists('trade_order_compliance_clearances');
    }
};
