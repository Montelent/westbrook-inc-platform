<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_order_pre_trade_risk_assessments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('trade_order_instruction_id')->constrained('trade_order_instructions')->restrictOnDelete();
            $table->string('decision', 12);
            $table->string('reason_code', 48);
            $table->string('summary', 1000);
            $table->foreignId('valuation_run_id')->nullable()->constrained('portfolio_valuation_runs')->restrictOnDelete();
            $table->decimal('reference_price', 24, 12)->nullable();
            $table->char('quote_currency_code', 3);
            $table->foreign('quote_currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->decimal('order_notional_amount', 28, 10)->nullable();
            $table->decimal('converted_order_notional_amount', 28, 10)->nullable();
            $table->char('base_currency_code', 3);
            $table->foreign('base_currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->decimal('projected_total_market_value', 28, 10)->nullable();
            $table->decimal('projected_max_single_instrument_weight', 18, 8)->nullable();
            $table->decimal('projected_instrument_hhi', 24, 8)->nullable();
            $table->jsonb('risk_limit_results');
            $table->jsonb('source_evidence');
            $table->foreignId('assessed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('assessed_at');
            $table->timestampsTz();
            $table->index(['trade_order_instruction_id', 'assessed_at'], 'westbrook_pretrade_risk_order_date_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE trade_order_pre_trade_risk_assessments
    ADD CONSTRAINT westbrook_pretrade_risk_decision CHECK (decision IN ('passed','blocked')),
    ADD CONSTRAINT westbrook_pretrade_risk_price CHECK (reference_price IS NULL OR reference_price > 0),
    ADD CONSTRAINT westbrook_pretrade_risk_notional CHECK (order_notional_amount IS NULL OR order_notional_amount >= 0),
    ADD CONSTRAINT westbrook_pretrade_risk_converted_notional CHECK (converted_order_notional_amount IS NULL OR converted_order_notional_amount >= 0),
    ADD CONSTRAINT westbrook_pretrade_risk_total CHECK (projected_total_market_value IS NULL OR projected_total_market_value >= 0),
    ADD CONSTRAINT westbrook_pretrade_risk_max_weight CHECK (projected_max_single_instrument_weight IS NULL OR projected_max_single_instrument_weight >= 0),
    ADD CONSTRAINT westbrook_pretrade_risk_hhi CHECK (projected_instrument_hhi IS NULL OR projected_instrument_hhi >= 0),
    ADD CONSTRAINT westbrook_pretrade_risk_results CHECK (jsonb_typeof(risk_limit_results) = 'array'),
    ADD CONSTRAINT westbrook_pretrade_risk_evidence CHECK (jsonb_typeof(source_evidence) = 'object');

CREATE OR REPLACE FUNCTION westbrook_guard_trade_order_pretrade_risk_assessment() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Pre-trade risk assessments are immutable audit records';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trade_order_pretrade_risk_assessment_guard
BEFORE UPDATE OR DELETE ON trade_order_pre_trade_risk_assessments
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trade_order_pretrade_risk_assessment();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_trade_order_pretrade_risk_assessment_guard ON trade_order_pre_trade_risk_assessments; DROP FUNCTION IF EXISTS westbrook_guard_trade_order_pretrade_risk_assessment();');
        }

        Schema::dropIfExists('trade_order_pre_trade_risk_assessments');
    }
};
