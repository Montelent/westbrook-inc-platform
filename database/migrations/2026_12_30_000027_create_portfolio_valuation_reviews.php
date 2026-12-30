<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portfolio_valuation_reviews', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('valuation_run_id')->constrained('portfolio_valuation_runs')->restrictOnDelete();
            $table->string('decision', 16);
            $table->string('note', 1000);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
            $table->unique('valuation_run_id');
            $table->index(['decision', 'reviewed_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE portfolio_valuation_reviews
    ADD CONSTRAINT westbrook_portfolio_valuation_review_decision CHECK (decision IN ('accepted','quarantined')),
    ADD CONSTRAINT westbrook_portfolio_valuation_review_note CHECK (length(trim(note)) >= 8);

CREATE OR REPLACE FUNCTION westbrook_guard_portfolio_valuation_review() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Portfolio valuation reviews are immutable and retained for audit';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_portfolio_valuation_review_guard
BEFORE UPDATE OR DELETE ON portfolio_valuation_reviews
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_portfolio_valuation_review();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_portfolio_valuation_review_guard ON portfolio_valuation_reviews; DROP FUNCTION IF EXISTS westbrook_guard_portfolio_valuation_review();');
        }

        Schema::dropIfExists('portfolio_valuation_reviews');
    }
};
