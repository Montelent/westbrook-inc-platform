<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portfolio_valuation_runs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('portfolio_id')->constrained('investment_portfolios')->restrictOnDelete();
            $table->date('valuation_date');
            $table->char('base_currency_code', 3);
            $table->foreign('base_currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->string('methodology_code', 48);
            $table->string('methodology_version', 24);
            $table->string('status', 16)->default('building');
            $table->decimal('total_market_value', 52, 22)->nullable();
            $table->unsignedInteger('position_count')->default(0);
            $table->unsignedInteger('valued_position_count')->default(0);
            $table->unsignedInteger('exception_count')->default(0);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('generated_at')->nullable();
            $table->timestampsTz();
            $table->index(['portfolio_id', 'valuation_date']);
            $table->index(['status', 'generated_at']);
        });

        Schema::create('portfolio_valuation_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('valuation_run_id')->constrained('portfolio_valuation_runs')->restrictOnDelete();
            $table->foreignId('position_snapshot_id')->constrained('portfolio_position_snapshots')->restrictOnDelete();
            $table->foreignId('instrument_id')->constrained('market_instruments')->restrictOnDelete();
            $table->foreignId('market_observation_id')->nullable()->constrained('market_data_observations')->restrictOnDelete();
            $table->decimal('quantity', 28, 10);
            $table->decimal('unit_price', 24, 12)->nullable();
            $table->char('quote_currency_code', 3)->nullable();
            $table->foreign('quote_currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->decimal('market_value_amount', 52, 22)->nullable();
            $table->string('status', 40);
            $table->text('reason')->nullable();
            $table->timestampsTz();
            $table->unique(['valuation_run_id', 'position_snapshot_id'], 'westbrook_valuation_line_source_unique');
            $table->index(['valuation_run_id', 'status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE portfolio_valuation_runs
    ADD CONSTRAINT westbrook_valuation_run_status CHECK (status IN ('building','complete','incomplete')),
    ADD CONSTRAINT westbrook_valuation_run_counts CHECK (
        valued_position_count <= position_count
        AND exception_count = position_count - valued_position_count
    ),
    ADD CONSTRAINT westbrook_valuation_run_total CHECK (
        (status = 'building' AND total_market_value IS NULL AND generated_at IS NULL)
        OR (status = 'incomplete' AND total_market_value IS NULL AND generated_at IS NOT NULL)
        OR (status = 'complete' AND total_market_value IS NOT NULL AND generated_at IS NOT NULL AND exception_count = 0)
    );

ALTER TABLE portfolio_valuation_lines
    ADD CONSTRAINT westbrook_valuation_line_status CHECK (status IN (
        'valued','unreviewed_position','quarantined_position','stale_position',
        'conflicting_position_sources','missing_price','unreviewed_price',
        'quarantined_price','stale_price','currency_mismatch'
    )),
    ADD CONSTRAINT westbrook_valuation_line_amount CHECK (
        (status = 'valued' AND unit_price > 0 AND quote_currency_code IS NOT NULL AND market_value_amount >= 0 AND market_observation_id IS NOT NULL)
        OR (status <> 'valued' AND market_value_amount IS NULL)
    );

CREATE OR REPLACE FUNCTION westbrook_guard_portfolio_valuation_run() RETURNS trigger AS $fn$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Portfolio valuation runs are retained for audit and cannot be deleted';
    END IF;
    IF OLD.status = 'building' AND NEW.status IN ('complete','incomplete')
       AND (to_jsonb(NEW) - ARRAY['status','total_market_value','position_count','valued_position_count','exception_count','generated_at','updated_at'])
         = (to_jsonb(OLD) - ARRAY['status','total_market_value','position_count','valued_position_count','exception_count','generated_at','updated_at']) THEN
        RETURN NEW;
    END IF;
    RAISE EXCEPTION 'Portfolio valuation runs are immutable after finalization';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_portfolio_valuation_run_guard
BEFORE UPDATE OR DELETE ON portfolio_valuation_runs
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_portfolio_valuation_run();

CREATE OR REPLACE FUNCTION westbrook_guard_portfolio_valuation_line() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Portfolio valuation lines are immutable and retained for audit';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_portfolio_valuation_line_guard
BEFORE UPDATE OR DELETE ON portfolio_valuation_lines
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_portfolio_valuation_line();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_portfolio_valuation_line_guard ON portfolio_valuation_lines; DROP FUNCTION IF EXISTS westbrook_guard_portfolio_valuation_line(); DROP TRIGGER IF EXISTS westbrook_portfolio_valuation_run_guard ON portfolio_valuation_runs; DROP FUNCTION IF EXISTS westbrook_guard_portfolio_valuation_run();');
        }

        Schema::dropIfExists('portfolio_valuation_lines');
        Schema::dropIfExists('portfolio_valuation_runs');
    }
};
