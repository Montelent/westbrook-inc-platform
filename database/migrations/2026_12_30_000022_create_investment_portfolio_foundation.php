<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investment_portfolios', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('portfolio_code', 48)->unique();
            $table->foreignId('investor_profile_id')->constrained('investor_profiles')->restrictOnDelete();
            $table->string('name', 180);
            $table->string('mandate_type', 24);
            $table->char('base_currency_code', 3);
            $table->foreign('base_currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->string('status', 16)->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['investor_profile_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('portfolio_position_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('portfolio_id')->constrained('investment_portfolios')->restrictOnDelete();
            $table->foreignId('instrument_id')->constrained('market_instruments')->restrictOnDelete();
            $table->date('as_of_date');
            $table->decimal('quantity', 28, 10);
            $table->decimal('book_cost_amount', 24, 8)->nullable();
            $table->char('book_cost_currency_code', 3)->nullable();
            $table->foreign('book_cost_currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->string('source_type', 16);
            $table->string('source_reference', 160);
            $table->char('payload_hash', 64);
            $table->string('quality_status', 16)->default('unreviewed');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('received_at');
            $table->timestampsTz();
            $table->unique(['portfolio_id', 'instrument_id', 'as_of_date', 'source_type', 'source_reference'], 'westbrook_portfolio_position_source_unique');
            $table->index(['portfolio_id', 'as_of_date']);
            $table->index(['instrument_id', 'as_of_date']);
            $table->index(['quality_status', 'as_of_date']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE investment_portfolios
    ADD CONSTRAINT westbrook_portfolio_mandate CHECK (mandate_type IN ('discretionary','advisory','model','fund')),
    ADD CONSTRAINT westbrook_portfolio_status CHECK (status IN ('draft','active','suspended','closed')),
    ADD CONSTRAINT westbrook_portfolio_name CHECK (length(trim(name)) >= 2);

ALTER TABLE portfolio_position_snapshots
    ADD CONSTRAINT westbrook_portfolio_position_quantity CHECK (quantity >= 0),
    ADD CONSTRAINT westbrook_portfolio_position_cost CHECK (
        (book_cost_amount IS NULL AND book_cost_currency_code IS NULL)
        OR (book_cost_amount >= 0 AND book_cost_currency_code IS NOT NULL)
    ),
    ADD CONSTRAINT westbrook_portfolio_position_source CHECK (source_type IN ('manual','provider','custodian')),
    ADD CONSTRAINT westbrook_portfolio_position_quality CHECK (quality_status IN ('unreviewed','accepted','quarantined')),
    ADD CONSTRAINT westbrook_portfolio_position_hash CHECK (payload_hash ~ '^[a-f0-9]{64}$');

CREATE OR REPLACE FUNCTION westbrook_guard_portfolio_position_snapshot() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Portfolio position snapshots are immutable; record a new snapshot instead';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_portfolio_position_snapshot_guard
BEFORE UPDATE OR DELETE ON portfolio_position_snapshots
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_portfolio_position_snapshot();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_portfolio_position_snapshot_guard ON portfolio_position_snapshots; DROP FUNCTION IF EXISTS westbrook_guard_portfolio_position_snapshot();');
        }

        Schema::dropIfExists('portfolio_position_snapshots');
        Schema::dropIfExists('investment_portfolios');
    }
};
