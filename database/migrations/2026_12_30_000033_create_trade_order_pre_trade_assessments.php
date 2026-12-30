<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_order_pre_trade_assessments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('trade_order_instruction_id')->constrained('trade_order_instructions')->restrictOnDelete();
            $table->string('decision', 12);
            $table->string('reason_code', 48);
            $table->string('summary', 1000);
            $table->decimal('requested_quantity', 28, 10);
            $table->decimal('reference_price', 24, 12)->nullable();
            $table->decimal('estimated_order_amount', 28, 10)->nullable();
            $table->decimal('verified_available_amount', 28, 10)->nullable();
            $table->decimal('verified_available_quantity', 28, 10)->nullable();
            $table->char('currency_code', 3);
            $table->jsonb('source_evidence');
            $table->foreignId('assessed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('assessed_at');
            $table->timestampsTz();
            $table->index(['trade_order_instruction_id', 'assessed_at'], 'westbrook_pretrade_order_date_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE trade_order_pre_trade_assessments
    ADD CONSTRAINT westbrook_pretrade_decision CHECK (decision IN ('passed','blocked')),
    ADD CONSTRAINT westbrook_pretrade_reason CHECK (length(trim(reason_code)) >= 3),
    ADD CONSTRAINT westbrook_pretrade_quantity CHECK (requested_quantity > 0),
    ADD CONSTRAINT westbrook_pretrade_price CHECK (reference_price IS NULL OR reference_price > 0),
    ADD CONSTRAINT westbrook_pretrade_amount CHECK (estimated_order_amount IS NULL OR estimated_order_amount >= 0),
    ADD CONSTRAINT westbrook_pretrade_available_amount CHECK (verified_available_amount IS NULL OR verified_available_amount >= 0),
    ADD CONSTRAINT westbrook_pretrade_available_quantity CHECK (verified_available_quantity IS NULL OR verified_available_quantity >= 0),
    ADD CONSTRAINT westbrook_pretrade_evidence CHECK (jsonb_typeof(source_evidence) = 'object');

CREATE OR REPLACE FUNCTION westbrook_guard_trade_order_pretrade_assessment() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Pre-trade assessments are immutable audit records';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trade_order_pretrade_assessment_guard
BEFORE UPDATE OR DELETE ON trade_order_pre_trade_assessments
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trade_order_pretrade_assessment();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_trade_order_pretrade_assessment_guard ON trade_order_pre_trade_assessments; DROP FUNCTION IF EXISTS westbrook_guard_trade_order_pretrade_assessment();');
        }

        Schema::dropIfExists('trade_order_pre_trade_assessments');
    }
};
