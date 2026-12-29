<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trader_activity_records', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('activity_code', 40)->unique();
            $table->foreignId('trader_profile_id')->constrained('trader_profiles')->restrictOnDelete();
            $table->foreignId('trader_mandate_assignment_id')->constrained('trader_mandate_assignments')->restrictOnDelete();
            $table->foreignId('trading_mandate_id')->constrained('trading_mandates')->restrictOnDelete();
            $table->date('trade_date');
            $table->timestampTz('executed_at');
            $table->string('instrument_name', 160);
            $table->string('instrument_code', 80)->nullable();
            $table->string('side', 8);
            $table->decimal('quantity', 24, 8);
            $table->decimal('execution_price', 24, 8);
            $table->char('currency_code', 3);
            $table->string('broker_reference', 120)->nullable();
            $table->string('source_type', 40);
            $table->string('source_reference', 255);
            $table->string('source_note', 1000);
            $table->string('status', 16)->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('update_note', 500)->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestampsTz();
            $table->index(['trader_profile_id', 'trade_date', 'status']);
            $table->index(['trading_mandate_id', 'trade_date', 'currency_code']);
            $table->index(['status', 'trade_date']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE trader_activity_records
    ADD CONSTRAINT westbrook_trader_activity_status CHECK (status IN ('draft', 'in_review', 'verified', 'rejected')),
    ADD CONSTRAINT westbrook_trader_activity_side CHECK (side IN ('buy', 'sell')),
    ADD CONSTRAINT westbrook_trader_activity_quantity CHECK (quantity > 0),
    ADD CONSTRAINT westbrook_trader_activity_price CHECK (execution_price > 0),
    ADD CONSTRAINT westbrook_trader_activity_currency CHECK (currency_code ~ '^[A-Z]{3}$'),
    ADD CONSTRAINT westbrook_trader_activity_source CHECK (source_type IN ('broker_statement', 'broker_report', 'mt5_export', 'manual_record', 'other'));

CREATE OR REPLACE FUNCTION westbrook_guard_trader_activity() RETURNS trigger AS $fn$
DECLARE assignment_row trader_mandate_assignments%ROWTYPE;
DECLARE profile_status varchar(16);
DECLARE mandate_status varchar(16);
DECLARE profile_user_id bigint;
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Trader activity records are retained for audit and cannot be deleted';
    END IF;

    SELECT * INTO assignment_row FROM trader_mandate_assignments
      WHERE id = NEW.trader_mandate_assignment_id FOR SHARE;
    IF NOT FOUND THEN RAISE EXCEPTION 'Trader mandate assignment does not exist'; END IF;
    SELECT status, user_id INTO profile_status, profile_user_id
      FROM trader_profiles WHERE id = NEW.trader_profile_id FOR SHARE;
    SELECT status INTO mandate_status FROM trading_mandates
      WHERE id = NEW.trading_mandate_id FOR SHARE;

    IF assignment_row.trader_profile_id <> NEW.trader_profile_id
       OR assignment_row.trading_mandate_id <> NEW.trading_mandate_id
       OR NEW.trade_date < assignment_row.effective_from
       OR (assignment_row.effective_to IS NOT NULL AND NEW.trade_date > assignment_row.effective_to) THEN
        RAISE EXCEPTION 'Activity must belong to an approved trader and mandate assignment covering the trade date';
    END IF;

    IF TG_OP = 'INSERT' THEN
        IF assignment_row.status <> 'active' OR profile_status <> 'approved' OR mandate_status <> 'approved'
           OR NEW.status <> 'draft' OR NEW.created_by <> profile_user_id THEN
            RAISE EXCEPTION 'Trader activity must begin as a draft created by the assigned trader';
        END IF;
        RETURN NEW;
    END IF;

    IF OLD.status = 'draft' AND NEW.status = 'draft'
       AND assignment_row.status = 'active' AND profile_status = 'approved' AND mandate_status = 'approved'
       AND NEW.updated_by = OLD.created_by
       AND length(trim(COALESCE(NEW.update_note, ''))) >= 8
       AND NEW.uuid = OLD.uuid AND NEW.activity_code = OLD.activity_code
       AND NEW.trader_profile_id = OLD.trader_profile_id
       AND NEW.trader_mandate_assignment_id = OLD.trader_mandate_assignment_id
       AND NEW.trading_mandate_id = OLD.trading_mandate_id
       AND NEW.created_by = OLD.created_by
       AND (to_jsonb(NEW) - ARRAY['trade_date','executed_at','instrument_name','instrument_code','side','quantity','execution_price','currency_code','broker_reference','source_type','source_reference','source_note','updated_by','update_note','updated_at'])
         = (to_jsonb(OLD) - ARRAY['trade_date','executed_at','instrument_name','instrument_code','side','quantity','execution_price','currency_code','broker_reference','source_type','source_reference','source_note','updated_by','update_note','updated_at']) THEN
        RETURN NEW;
    END IF;

    IF OLD.status = 'draft' AND NEW.status = 'in_review'
       AND assignment_row.status = 'active' AND profile_status = 'approved' AND mandate_status = 'approved'
       AND NEW.submitted_at IS NOT NULL
       AND (to_jsonb(NEW) - ARRAY['status','submitted_at','updated_at']) = (to_jsonb(OLD) - ARRAY['status','submitted_at','updated_at']) THEN
        RETURN NEW;
    END IF;

    IF OLD.status = 'in_review' AND NEW.status IN ('verified','rejected')
       AND NEW.reviewed_by IS NOT NULL AND NEW.reviewed_by <> OLD.created_by
       AND NEW.reviewed_at IS NOT NULL AND length(trim(COALESCE(NEW.review_note, ''))) >= 8
       AND (to_jsonb(NEW) - ARRAY['status','reviewed_by','reviewed_at','review_note','updated_at']) = (to_jsonb(OLD) - ARRAY['status','reviewed_by','reviewed_at','review_note','updated_at']) THEN
        RETURN NEW;
    END IF;

    RAISE EXCEPTION 'Trader activity records may only change through controlled workflow transitions';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trader_activity_guard
BEFORE INSERT OR UPDATE OR DELETE ON trader_activity_records
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trader_activity();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_trader_activity_guard ON trader_activity_records; DROP FUNCTION IF EXISTS westbrook_guard_trader_activity();');
        }

        Schema::dropIfExists('trader_activity_records');
    }
};
