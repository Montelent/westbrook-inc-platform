<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portfolio_position_reviews', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('position_snapshot_id')->constrained('portfolio_position_snapshots')->restrictOnDelete();
            $table->string('decision', 16);
            $table->string('note', 1000);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
            $table->unique('position_snapshot_id');
            $table->index(['decision', 'reviewed_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE portfolio_position_reviews
    ADD CONSTRAINT westbrook_portfolio_position_review_decision CHECK (decision IN ('accepted','quarantined')),
    ADD CONSTRAINT westbrook_portfolio_position_review_note CHECK (length(trim(note)) >= 8);

CREATE OR REPLACE FUNCTION westbrook_guard_portfolio_position_review() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Portfolio position reviews are immutable and retained for audit';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_portfolio_position_review_guard
BEFORE UPDATE OR DELETE ON portfolio_position_reviews
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_portfolio_position_review();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_portfolio_position_review_guard ON portfolio_position_reviews; DROP FUNCTION IF EXISTS westbrook_guard_portfolio_position_review();');
        }

        Schema::dropIfExists('portfolio_position_reviews');
    }
};
