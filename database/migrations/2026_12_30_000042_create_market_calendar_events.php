<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_calendar_events', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('event_type', 32);
            $table->string('title', 180);
            $table->string('description', 1000);
            $table->char('country_code', 2)->nullable();
            $table->char('currency_code', 3)->nullable();
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->timestampTz('scheduled_at');
            $table->boolean('is_all_day')->default(false);
            $table->string('impact', 12)->default('medium');
            $table->string('source_type', 16);
            $table->string('source_reference', 180);
            $table->char('payload_hash', 64);
            $table->string('status', 16)->default('scheduled');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['scheduled_at', 'status', 'event_type']);
            $table->index(['country_code', 'currency_code']);
        });

        Schema::create('market_calendar_event_reviews', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('market_calendar_event_id')->constrained('market_calendar_events')->restrictOnDelete();
            $table->string('decision', 16);
            $table->string('note', 1000);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
            $table->unique('market_calendar_event_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE market_calendar_events
    ADD CONSTRAINT westbrook_market_calendar_type CHECK (event_type IN ('economic_release','central_bank','earnings','market_holiday','investment_maturity')),
    ADD CONSTRAINT westbrook_market_calendar_impact CHECK (impact IN ('low','medium','high','critical')),
    ADD CONSTRAINT westbrook_market_calendar_source CHECK (source_type IN ('manual','public_notice','provider_report')),
    ADD CONSTRAINT westbrook_market_calendar_status CHECK (status IN ('scheduled','cancelled')),
    ADD CONSTRAINT westbrook_market_calendar_country CHECK (country_code IS NULL OR country_code ~ '^[A-Z]{2}$'),
    ADD CONSTRAINT westbrook_market_calendar_hash CHECK (payload_hash ~ '^[a-f0-9]{64}$');

ALTER TABLE market_calendar_event_reviews
    ADD CONSTRAINT westbrook_market_calendar_review_decision CHECK (decision IN ('accepted','quarantined')),
    ADD CONSTRAINT westbrook_market_calendar_review_note CHECK (length(trim(note)) >= 8);

CREATE OR REPLACE FUNCTION westbrook_guard_market_calendar_event() RETURNS trigger AS $fn$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Market calendar events cannot be deleted';
    END IF;
    IF (to_jsonb(NEW) - ARRAY['status','updated_at']) <> (to_jsonb(OLD) - ARRAY['status','updated_at']) THEN
        RAISE EXCEPTION 'Market calendar event source data is immutable';
    END IF;
    RETURN NEW;
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_market_calendar_event_guard
BEFORE UPDATE OR DELETE ON market_calendar_events
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_market_calendar_event();

CREATE OR REPLACE FUNCTION westbrook_guard_market_calendar_event_review() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Market calendar event reviews are immutable';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_market_calendar_event_review_guard
BEFORE UPDATE OR DELETE ON market_calendar_event_reviews
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_market_calendar_event_review();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_market_calendar_event_review_guard ON market_calendar_event_reviews; DROP FUNCTION IF EXISTS westbrook_guard_market_calendar_event_review(); DROP TRIGGER IF EXISTS westbrook_market_calendar_event_guard ON market_calendar_events; DROP FUNCTION IF EXISTS westbrook_guard_market_calendar_event();');
        }

        Schema::dropIfExists('market_calendar_event_reviews');
        Schema::dropIfExists('market_calendar_events');
    }
};
