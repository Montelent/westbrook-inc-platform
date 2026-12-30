<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('investment_portfolios', function (Blueprint $table): void {
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 1000)->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE investment_portfolios DROP CONSTRAINT IF EXISTS westbrook_portfolio_status;
ALTER TABLE investment_portfolios
    ADD CONSTRAINT westbrook_portfolio_status CHECK (status IN ('draft','in_review','active','rejected','suspended','closed'));

CREATE OR REPLACE FUNCTION westbrook_guard_portfolio_activation() RETURNS trigger AS $fn$
BEGIN
    IF OLD.status = 'draft' AND NEW.status = 'in_review'
       AND NEW.submitted_at IS NOT NULL
       AND NEW.reviewed_by IS NULL AND NEW.reviewed_at IS NULL AND NEW.review_note IS NULL
       AND (to_jsonb(NEW) - ARRAY['status','submitted_at','updated_at'])
         = (to_jsonb(OLD) - ARRAY['status','submitted_at','updated_at']) THEN
        RETURN NEW;
    END IF;

    IF OLD.status = 'rejected' AND NEW.status = 'in_review'
       AND NEW.submitted_at IS NOT NULL
       AND NEW.reviewed_by IS NULL AND NEW.reviewed_at IS NULL AND NEW.review_note IS NULL
       AND (to_jsonb(NEW) - ARRAY['status','submitted_at','reviewed_by','reviewed_at','review_note','updated_at'])
         = (to_jsonb(OLD) - ARRAY['status','submitted_at','reviewed_by','reviewed_at','review_note','updated_at']) THEN
        RETURN NEW;
    END IF;

    IF OLD.status = 'in_review' AND NEW.status IN ('active','rejected')
       AND NEW.reviewed_by IS NOT NULL AND NEW.reviewed_by <> OLD.created_by
       AND NEW.reviewed_at IS NOT NULL AND length(trim(COALESCE(NEW.review_note, ''))) >= 8
       AND (to_jsonb(NEW) - ARRAY['status','reviewed_by','reviewed_at','review_note','updated_at'])
         = (to_jsonb(OLD) - ARRAY['status','reviewed_by','reviewed_at','review_note','updated_at']) THEN
        RETURN NEW;
    END IF;

    RAISE EXCEPTION 'Portfolio status may only change through the controlled activation workflow';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_portfolio_activation_guard
BEFORE UPDATE ON investment_portfolios
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_portfolio_activation();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_portfolio_activation_guard ON investment_portfolios; DROP FUNCTION IF EXISTS westbrook_guard_portfolio_activation(); ALTER TABLE investment_portfolios DROP CONSTRAINT IF EXISTS westbrook_portfolio_status; ALTER TABLE investment_portfolios ADD CONSTRAINT westbrook_portfolio_status CHECK (status IN (\'draft\',\'active\',\'suspended\',\'closed\'));');
        }

        Schema::table('investment_portfolios', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['submitted_at', 'reviewed_at', 'review_note']);
        });
    }
};
