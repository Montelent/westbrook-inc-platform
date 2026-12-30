<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_order_instructions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('order_reference', 48)->unique();
            $table->foreignId('trader_profile_id')->constrained('trader_profiles')->restrictOnDelete();
            $table->foreignId('trader_mandate_assignment_id')->constrained('trader_mandate_assignments')->restrictOnDelete();
            $table->foreignId('trading_mandate_id')->constrained('trading_mandates')->restrictOnDelete();
            $table->foreignId('portfolio_id')->constrained('investment_portfolios')->restrictOnDelete();
            $table->foreignId('instrument_id')->constrained('market_instruments')->restrictOnDelete();
            $table->string('side', 8);
            $table->string('order_type', 8);
            $table->decimal('quantity', 28, 10);
            $table->decimal('limit_price', 24, 12)->nullable();
            $table->char('currency_code', 3);
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->string('validity', 8)->default('day');
            $table->string('status', 16)->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 1000)->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('cancelled_at')->nullable();
            $table->string('cancellation_reason', 1000)->nullable();
            $table->timestampsTz();
            $table->index(['portfolio_id', 'status', 'created_at']);
            $table->index(['trader_profile_id', 'status', 'created_at']);
            $table->index(['instrument_id', 'status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE trade_order_instructions
    ADD CONSTRAINT westbrook_trade_order_side CHECK (side IN ('buy','sell')),
    ADD CONSTRAINT westbrook_trade_order_type CHECK (order_type IN ('market','limit')),
    ADD CONSTRAINT westbrook_trade_order_quantity CHECK (quantity > 0),
    ADD CONSTRAINT westbrook_trade_order_price CHECK (
        (order_type = 'market' AND limit_price IS NULL)
        OR (order_type = 'limit' AND limit_price > 0)
    ),
    ADD CONSTRAINT westbrook_trade_order_validity CHECK (validity IN ('day','gtc')),
    ADD CONSTRAINT westbrook_trade_order_status CHECK (status IN ('draft','in_review','approved','rejected','cancelled'));

CREATE OR REPLACE FUNCTION westbrook_validate_trade_order_scope() RETURNS trigger AS $fn$
DECLARE
    assignment_row trader_mandate_assignments%ROWTYPE;
    profile_status varchar(16);
    profile_user_id bigint;
    mandate_row trading_mandates%ROWTYPE;
    portfolio_status varchar(16);
    instrument_row market_instruments%ROWTYPE;
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Trade order instructions are retained for audit and cannot be deleted';
    END IF;

    IF TG_OP = 'INSERT' OR (TG_OP = 'UPDATE' AND NEW.status IN ('in_review','approved')) THEN
        SELECT * INTO assignment_row FROM trader_mandate_assignments WHERE id = NEW.trader_mandate_assignment_id FOR UPDATE;
        SELECT status, user_id INTO profile_status, profile_user_id FROM trader_profiles WHERE id = NEW.trader_profile_id FOR UPDATE;
        SELECT * INTO mandate_row FROM trading_mandates WHERE id = NEW.trading_mandate_id FOR UPDATE;
        SELECT status INTO portfolio_status FROM investment_portfolios WHERE id = NEW.portfolio_id FOR UPDATE;
        SELECT * INTO instrument_row FROM market_instruments WHERE id = NEW.instrument_id FOR UPDATE;

        IF assignment_row.status <> 'active'
            OR assignment_row.trader_profile_id <> NEW.trader_profile_id
            OR assignment_row.trading_mandate_id <> NEW.trading_mandate_id
            OR assignment_row.portfolio_id IS NULL
            OR assignment_row.portfolio_id <> NEW.portfolio_id
            OR assignment_row.effective_from > CURRENT_DATE
            OR (assignment_row.effective_to IS NOT NULL AND assignment_row.effective_to < CURRENT_DATE)
            OR profile_status <> 'approved'
            OR profile_user_id <> NEW.created_by
            OR mandate_row.status <> 'approved'
            OR portfolio_status <> 'active'
            OR NOT instrument_row.is_active
            OR instrument_row.quote_currency_code <> NEW.currency_code THEN
            RAISE EXCEPTION 'Trade instruction requires an active portfolio-bound trader mandate and an eligible instrument';
        END IF;

        IF NOT EXISTS (
            SELECT 1
            FROM json_array_elements_text(mandate_row.permitted_instruments) AS permitted(value)
            WHERE lower(permitted.value) IN (lower(instrument_row.asset_class), lower(instrument_row.symbol))
                OR (instrument_row.asset_class = 'equity' AND lower(permitted.value) = 'equities')
                OR (instrument_row.asset_class = 'fund' AND lower(permitted.value) = 'funds')
                OR (instrument_row.asset_class = 'bond' AND lower(permitted.value) IN ('bonds','fixed_income','fixed income'))
                OR (instrument_row.asset_class = 'index' AND lower(permitted.value) IN ('indices','indexes'))
                OR (instrument_row.asset_class = 'fx_pair' AND lower(permitted.value) IN ('fx','fx_pairs','currency_pairs'))
                OR (instrument_row.asset_class = 'commodity' AND lower(permitted.value) = 'commodities')
                OR (instrument_row.asset_class = 'crypto' AND lower(permitted.value) IN ('cryptocurrencies','digital_assets'))
        ) THEN
            RAISE EXCEPTION 'Instrument is outside the approved trading mandate';
        END IF;
    END IF;

    RETURN NEW;
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trade_order_scope_guard
BEFORE INSERT OR UPDATE OR DELETE ON trade_order_instructions
FOR EACH ROW EXECUTE FUNCTION westbrook_validate_trade_order_scope();

CREATE OR REPLACE FUNCTION westbrook_guard_trade_order_workflow() RETURNS trigger AS $fn$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Trade order instructions cannot be deleted';
    END IF;
    IF TG_OP = 'INSERT' THEN
        IF NEW.status <> 'draft' THEN RAISE EXCEPTION 'Trade instructions must begin as drafts'; END IF;
        RETURN NEW;
    END IF;
    IF OLD.status = 'draft' AND NEW.status = 'in_review'
        AND NEW.submitted_at IS NOT NULL
        AND (to_jsonb(NEW) - ARRAY['status','submitted_at','updated_at']) = (to_jsonb(OLD) - ARRAY['status','submitted_at','updated_at']) THEN
        RETURN NEW;
    END IF;
    IF OLD.status = 'in_review' AND NEW.status IN ('approved','rejected')
        AND NEW.reviewed_by IS NOT NULL AND NEW.reviewed_by <> OLD.created_by
        AND NEW.reviewed_at IS NOT NULL AND length(trim(COALESCE(NEW.review_note, ''))) >= 8
        AND (to_jsonb(NEW) - ARRAY['status','reviewed_by','reviewed_at','review_note','updated_at']) = (to_jsonb(OLD) - ARRAY['status','reviewed_by','reviewed_at','review_note','updated_at']) THEN
        RETURN NEW;
    END IF;
    IF OLD.status IN ('draft','in_review','approved') AND NEW.status = 'cancelled'
        AND NEW.cancelled_by IS NOT NULL AND NEW.cancelled_at IS NOT NULL
        AND length(trim(COALESCE(NEW.cancellation_reason, ''))) >= 8
        AND (to_jsonb(NEW) - ARRAY['status','cancelled_by','cancelled_at','cancellation_reason','updated_at']) = (to_jsonb(OLD) - ARRAY['status','cancelled_by','cancelled_at','cancellation_reason','updated_at']) THEN
        RETURN NEW;
    END IF;
    RAISE EXCEPTION 'Trade order instructions may only change through controlled review or cancellation';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trade_order_workflow_guard
BEFORE INSERT OR UPDATE OR DELETE ON trade_order_instructions
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trade_order_workflow();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_trade_order_workflow_guard ON trade_order_instructions; DROP FUNCTION IF EXISTS westbrook_guard_trade_order_workflow(); DROP TRIGGER IF EXISTS westbrook_trade_order_scope_guard ON trade_order_instructions; DROP FUNCTION IF EXISTS westbrook_validate_trade_order_scope();');
        }

        Schema::dropIfExists('trade_order_instructions');
    }
};
