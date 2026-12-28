<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_observation_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('risk_observation_id')->constrained('risk_observations')->restrictOnDelete();
            $table->string('status', 16);
            $table->string('note', 500);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at');
            $table->timestampTz('created_at');
            $table->index(['risk_observation_id', 'id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE risk_observation_reviews
    ADD CONSTRAINT westbrook_risk_observation_review_status
    CHECK (status IN ('under_review', 'resolved', 'dismissed'));

CREATE OR REPLACE FUNCTION westbrook_guard_risk_observation_review() RETURNS trigger AS $fn$
DECLARE observation_row risk_observations%ROWTYPE;
DECLARE latest_status varchar(16);
BEGIN
    IF TG_OP <> 'INSERT' THEN
        RAISE EXCEPTION 'Risk observation review events are append-only';
    END IF;

    SELECT * INTO observation_row
    FROM risk_observations
    WHERE id = NEW.risk_observation_id
    FOR UPDATE;

    IF observation_row.id IS NULL
        OR observation_row.recorded_by = NEW.reviewed_by
        OR length(trim(COALESCE(NEW.note, ''))) < 8 THEN
        RAISE EXCEPTION 'Risk observation review requires an independent reviewer and reason';
    END IF;

    SELECT status INTO latest_status
    FROM risk_observation_reviews
    WHERE risk_observation_id = NEW.risk_observation_id
    ORDER BY id DESC
    LIMIT 1;

    IF latest_status IS NULL AND NEW.status <> 'under_review' THEN
        RAISE EXCEPTION 'An observation must enter review before it can be resolved or dismissed';
    ELSIF latest_status = 'under_review' AND NEW.status NOT IN ('resolved', 'dismissed') THEN
        RAISE EXCEPTION 'An observation under review can only be resolved or dismissed';
    ELSIF latest_status IN ('resolved', 'dismissed') THEN
        RAISE EXCEPTION 'A resolved or dismissed observation cannot be reopened';
    END IF;

    RETURN NEW;
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_risk_observation_review_guard
BEFORE INSERT OR UPDATE OR DELETE ON risk_observation_reviews
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_risk_observation_review();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_risk_observation_review_guard ON risk_observation_reviews; DROP FUNCTION IF EXISTS westbrook_guard_risk_observation_review();');
        }

        Schema::dropIfExists('risk_observation_reviews');
    }
};
