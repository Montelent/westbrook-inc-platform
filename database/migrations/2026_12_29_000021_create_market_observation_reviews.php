<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_observation_reviews', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('observation_id')->constrained('market_data_observations')->restrictOnDelete();
            $table->string('decision', 16);
            $table->string('note', 1000);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
            $table->unique('observation_id');
            $table->index(['decision', 'reviewed_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE market_observation_reviews
    ADD CONSTRAINT westbrook_market_review_decision CHECK (decision IN ('accepted','quarantined')),
    ADD CONSTRAINT westbrook_market_review_note CHECK (length(trim(note)) >= 8);

CREATE OR REPLACE FUNCTION westbrook_guard_market_observation_review() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Market observation reviews are immutable and retained for audit';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_market_observation_review_guard
BEFORE UPDATE OR DELETE ON market_observation_reviews
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_market_observation_review();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_market_observation_review_guard ON market_observation_reviews; DROP FUNCTION IF EXISTS westbrook_guard_market_observation_review();');
        }

        Schema::dropIfExists('market_observation_reviews');
    }
};
