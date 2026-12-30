<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_insight_drafts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('portfolio_id')->constrained('investment_portfolios')->restrictOnDelete();
            $table->string('insight_type', 32);
            $table->string('generation_type', 16);
            $table->string('provider_code', 64);
            $table->string('model_name', 120);
            $table->string('prompt_version', 64);
            $table->text('content');
            $table->jsonb('source_snapshot');
            $table->char('source_hash', 64);
            $table->string('status', 16)->default('draft');
            $table->foreignId('generated_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('generated_at');
            $table->timestampsTz();
            $table->index(['portfolio_id', 'insight_type', 'generated_at']);
        });

        Schema::create('financial_insight_reviews', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('financial_insight_draft_id')->unique()->constrained('financial_insight_drafts')->restrictOnDelete();
            $table->string('decision', 16);
            $table->string('note', 1000);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE financial_insight_drafts
    ADD CONSTRAINT westbrook_financial_insight_type CHECK (insight_type IN ('portfolio_summary','valuation_movement','risk_overview')),
    ADD CONSTRAINT westbrook_financial_insight_generation CHECK (generation_type IN ('deterministic','ai')),
    ADD CONSTRAINT westbrook_financial_insight_status CHECK (status IN ('draft','approved','rejected')),
    ADD CONSTRAINT westbrook_financial_insight_snapshot CHECK (jsonb_typeof(source_snapshot) = 'object'),
    ADD CONSTRAINT westbrook_financial_insight_hash CHECK (source_hash ~ '^[a-f0-9]{64}$');

ALTER TABLE financial_insight_reviews
    ADD CONSTRAINT westbrook_financial_insight_review_decision CHECK (decision IN ('approved','rejected')),
    ADD CONSTRAINT westbrook_financial_insight_review_note CHECK (length(trim(note)) >= 8);

CREATE OR REPLACE FUNCTION westbrook_guard_financial_insight_draft() RETURNS trigger AS $fn$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Financial insight drafts are retained for audit';
    END IF;
    IF (to_jsonb(NEW) - ARRAY['status','updated_at']) <> (to_jsonb(OLD) - ARRAY['status','updated_at']) THEN
        RAISE EXCEPTION 'Financial insight content and source provenance are immutable';
    END IF;
    RETURN NEW;
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_financial_insight_draft_guard
BEFORE UPDATE OR DELETE ON financial_insight_drafts
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_financial_insight_draft();

CREATE OR REPLACE FUNCTION westbrook_guard_financial_insight_review() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Financial insight reviews are immutable';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_financial_insight_review_guard
BEFORE UPDATE OR DELETE ON financial_insight_reviews
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_financial_insight_review();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_financial_insight_review_guard ON financial_insight_reviews; DROP FUNCTION IF EXISTS westbrook_guard_financial_insight_review(); DROP TRIGGER IF EXISTS westbrook_financial_insight_draft_guard ON financial_insight_drafts; DROP FUNCTION IF EXISTS westbrook_guard_financial_insight_draft();');
        }

        Schema::dropIfExists('financial_insight_reviews');
        Schema::dropIfExists('financial_insight_drafts');
    }
};
