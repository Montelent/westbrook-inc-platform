<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currency_exchange_rates', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->char('base_currency_code', 3);
            $table->foreign('base_currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->char('quote_currency_code', 3);
            $table->foreign('quote_currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->decimal('rate', 24, 12);
            $table->timestampTz('effective_at');
            $table->string('source_type', 32);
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
            $table->index(['base_currency_code', 'quote_currency_code', 'effective_at'], 'westbrook_fx_pair_effective_idx');
            $table->index(['status', 'effective_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE currency_exchange_rates
    ADD CONSTRAINT westbrook_fx_rate_positive CHECK (rate > 0),
    ADD CONSTRAINT westbrook_fx_distinct_currencies CHECK (base_currency_code <> quote_currency_code),
    ADD CONSTRAINT westbrook_fx_status CHECK (status IN ('draft','in_review','verified','rejected')),
    ADD CONSTRAINT westbrook_fx_source CHECK (source_type IN ('published_reference','bank_quote','broker_quote','manual_other'));

CREATE OR REPLACE FUNCTION westbrook_guard_currency_exchange_rate() RETURNS trigger AS $fn$
DECLARE base_active boolean;
DECLARE quote_active boolean;
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'FX reference-rate records are retained for audit and cannot be deleted';
    END IF;

    SELECT is_active INTO base_active FROM currencies WHERE code = NEW.base_currency_code FOR SHARE;
    SELECT is_active INTO quote_active FROM currencies WHERE code = NEW.quote_currency_code FOR SHARE;
    IF base_active IS NULL OR quote_active IS NULL THEN
        RAISE EXCEPTION 'Both currencies must exist in the currency reference table';
    END IF;

    IF TG_OP = 'INSERT' THEN
        IF NEW.status <> 'draft' OR NEW.created_by IS NULL OR NOT base_active OR NOT quote_active THEN
            RAISE EXCEPTION 'FX rate records must begin as drafts for active currencies';
        END IF;
        RETURN NEW;
    END IF;

    IF OLD.status = 'draft' AND NEW.status = 'draft'
       AND base_active AND quote_active
       AND NEW.updated_by = OLD.created_by
       AND length(trim(COALESCE(NEW.update_note, ''))) >= 8
       AND NEW.uuid = OLD.uuid AND NEW.created_by = OLD.created_by
       AND (to_jsonb(NEW) - ARRAY['base_currency_code','quote_currency_code','rate','effective_at','source_type','source_reference','source_note','updated_by','update_note','updated_at'])
         = (to_jsonb(OLD) - ARRAY['base_currency_code','quote_currency_code','rate','effective_at','source_type','source_reference','source_note','updated_by','update_note','updated_at']) THEN
        RETURN NEW;
    END IF;

    IF OLD.status = 'draft' AND NEW.status = 'in_review'
       AND NEW.submitted_at IS NOT NULL
       AND (to_jsonb(NEW) - ARRAY['status','submitted_at','updated_at']) = (to_jsonb(OLD) - ARRAY['status','submitted_at','updated_at']) THEN
        RETURN NEW;
    END IF;

    IF OLD.status = 'in_review' AND NEW.status IN ('verified','rejected')
       AND NEW.reviewed_by IS NOT NULL AND NEW.reviewed_by <> OLD.created_by
       AND NEW.reviewed_at IS NOT NULL AND length(trim(COALESCE(NEW.review_note, ''))) >= 8
       AND (to_jsonb(NEW) - ARRAY['status','reviewed_by','reviewed_at','review_note','updated_at'])
         = (to_jsonb(OLD) - ARRAY['status','reviewed_by','reviewed_at','review_note','updated_at']) THEN
        RETURN NEW;
    END IF;

    RAISE EXCEPTION 'FX reference rates may only change through controlled workflow transitions';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_fx_rate_guard
BEFORE INSERT OR UPDATE OR DELETE ON currency_exchange_rates
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_currency_exchange_rate();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_fx_rate_guard ON currency_exchange_rates; DROP FUNCTION IF EXISTS westbrook_guard_currency_exchange_rate();');
        }

        Schema::dropIfExists('currency_exchange_rates');
    }
};
