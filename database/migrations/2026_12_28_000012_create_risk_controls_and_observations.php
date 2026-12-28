<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_controls', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('control_key', 80);
            $table->unsignedInteger('version');
            $table->string('name', 160);
            $table->string('description', 1000);
            $table->string('metric_key', 80);
            $table->string('measurement_unit', 32);
            $table->string('comparator', 3);
            $table->decimal('threshold', 24, 8);
            $table->char('currency_code', 3)->nullable();
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->string('scope_type', 20);
            $table->string('scope_reference', 120)->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('status', 16)->default('draft');
            $table->foreignId('supersedes_id')->nullable()->constrained('risk_controls')->restrictOnDelete();
            $table->string('idempotency_key', 100)->unique();
            $table->char('payload_hash', 64);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->foreignId('retired_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('retired_at')->nullable();
            $table->string('retirement_reason', 500)->nullable();
            $table->timestampsTz();
            $table->unique(['control_key', 'version']);
            $table->index(['status', 'effective_from', 'effective_to']);
            $table->index(['metric_key', 'scope_type', 'scope_reference']);
        });

        Schema::create('risk_observations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('risk_control_id')->constrained('risk_controls')->restrictOnDelete();
            $table->decimal('observed_value', 24, 8);
            $table->string('measurement_unit', 32);
            $table->char('currency_code', 3)->nullable();
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->string('scope_type', 20);
            $table->string('scope_reference', 120)->nullable();
            $table->string('source_type', 16);
            $table->string('verification_status', 16);
            $table->string('source_reference', 160)->nullable();
            $table->timestampTz('observed_at');
            $table->string('notes', 1000);
            $table->boolean('is_exception');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');
            $table->index(['risk_control_id', 'observed_at']);
            $table->index(['is_exception', 'observed_at']);
        });

        Schema::create('risk_observation_verifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('risk_observation_id')->unique()->constrained('risk_observations')->restrictOnDelete();
            $table->foreignId('verified_by')->constrained('users')->restrictOnDelete();
            $table->string('verification_note', 500);
            $table->timestampTz('verified_at');
            $table->timestampTz('created_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE risk_controls
    ADD CONSTRAINT westbrook_risk_control_version CHECK (version > 0),
    ADD CONSTRAINT westbrook_risk_control_comparator CHECK (comparator IN ('>', '>=', '<', '<=')),
    ADD CONSTRAINT westbrook_risk_control_scope CHECK (
        (scope_type = 'platform' AND scope_reference IS NULL)
        OR (scope_type IN ('trader', 'portfolio') AND scope_reference IS NOT NULL)
    ),
    ADD CONSTRAINT westbrook_risk_control_dates CHECK (effective_to IS NULL OR effective_to >= effective_from),
    ADD CONSTRAINT westbrook_risk_control_status CHECK (status IN ('draft', 'in_review', 'approved', 'rejected', 'retired'));

ALTER TABLE risk_observations
    ADD CONSTRAINT westbrook_risk_observation_source CHECK (source_type IN ('system', 'external', 'manual', 'estimated')),
    ADD CONSTRAINT westbrook_risk_observation_verification CHECK (
        (source_type IN ('system', 'external', 'manual') AND verification_status = 'unverified')
        OR (source_type = 'estimated' AND verification_status = 'estimated')
    ),
    ADD CONSTRAINT westbrook_risk_observation_scope CHECK (
        (scope_type = 'platform' AND scope_reference IS NULL)
        OR (scope_type IN ('trader', 'portfolio') AND scope_reference IS NOT NULL)
    );

CREATE OR REPLACE FUNCTION westbrook_guard_risk_control() RETURNS trigger AS $fn$
DECLARE parent_control risk_controls%ROWTYPE;
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Risk controls are retained for audit and cannot be deleted';
    END IF;
    IF TG_OP = 'INSERT' THEN
        IF NEW.status <> 'draft' THEN
            RAISE EXCEPTION 'Risk controls must be created as drafts';
        END IF;
        IF NEW.supersedes_id IS NOT NULL THEN
            SELECT * INTO parent_control FROM risk_controls WHERE id = NEW.supersedes_id FOR UPDATE;
            IF parent_control.id IS NULL OR parent_control.control_key <> NEW.control_key
                OR NEW.version <> parent_control.version + 1
                OR parent_control.status NOT IN ('retired', 'rejected') THEN
                RAISE EXCEPTION 'A new risk control version must supersede the latest retired or rejected version';
            END IF;
        ELSIF NEW.version <> 1 THEN
            RAISE EXCEPTION 'The first risk control version must be version 1';
        END IF;
        RETURN NEW;
    END IF;

    IF OLD.status = 'draft' AND NEW.status = 'in_review'
        AND OLD.submitted_at IS NULL AND NEW.submitted_at IS NOT NULL
        AND (to_jsonb(NEW) - ARRAY['status', 'submitted_at', 'updated_at']) = (to_jsonb(OLD) - ARRAY['status', 'submitted_at', 'updated_at']) THEN
        RETURN NEW;
    END IF;

    IF OLD.status = 'in_review' AND NEW.status IN ('approved', 'rejected')
        AND NEW.reviewed_by IS NOT NULL AND NEW.reviewed_by <> NEW.created_by
        AND NEW.reviewed_at IS NOT NULL AND length(trim(COALESCE(NEW.review_note, ''))) >= 8
        AND (to_jsonb(NEW) - ARRAY['status', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_at']) = (to_jsonb(OLD) - ARRAY['status', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_at']) THEN
        RETURN NEW;
    END IF;

    IF OLD.status = 'approved' AND NEW.status = 'retired'
        AND NEW.retired_by IS NOT NULL AND NEW.retired_by <> OLD.created_by AND NEW.retired_at IS NOT NULL
        AND length(trim(COALESCE(NEW.retirement_reason, ''))) >= 8
        AND (to_jsonb(NEW) - ARRAY['status', 'retired_by', 'retired_at', 'retirement_reason', 'updated_at']) = (to_jsonb(OLD) - ARRAY['status', 'retired_by', 'retired_at', 'retirement_reason', 'updated_at']) THEN
        RETURN NEW;
    END IF;

    RAISE EXCEPTION 'Risk controls may only change through approved workflow transitions';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_risk_control_guard
BEFORE INSERT OR UPDATE OR DELETE ON risk_controls
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_risk_control();

CREATE OR REPLACE FUNCTION westbrook_guard_risk_observation() RETURNS trigger AS $fn$
DECLARE control_row risk_controls%ROWTYPE;
BEGIN
    IF TG_OP = 'INSERT' THEN
        SELECT * INTO control_row FROM risk_controls WHERE id = NEW.risk_control_id;
        IF control_row.id IS NULL OR control_row.status <> 'approved'
            OR NEW.observed_at > clock_timestamp() + interval '5 minutes'
            OR NEW.observed_at::date < control_row.effective_from
            OR (control_row.effective_to IS NOT NULL AND NEW.observed_at::date > control_row.effective_to)
            OR NEW.measurement_unit <> control_row.measurement_unit
            OR NEW.currency_code IS DISTINCT FROM control_row.currency_code
            OR NEW.scope_type <> control_row.scope_type
            OR NEW.scope_reference IS DISTINCT FROM control_row.scope_reference
            OR length(trim(COALESCE(NEW.notes, ''))) < 8 THEN
            RAISE EXCEPTION 'Risk observation does not match an approved, effective control or has invalid provenance';
        END IF;

        NEW.is_exception := CASE control_row.comparator
            WHEN '>' THEN NEW.observed_value > control_row.threshold
            WHEN '>=' THEN NEW.observed_value >= control_row.threshold
            WHEN '<' THEN NEW.observed_value < control_row.threshold
            WHEN '<=' THEN NEW.observed_value <= control_row.threshold
            ELSE FALSE
        END;
        RETURN NEW;
    END IF;

    RAISE EXCEPTION 'Risk observations are append-only and cannot be changed or deleted';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_risk_observation_guard
BEFORE INSERT OR UPDATE OR DELETE ON risk_observations
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_risk_observation();

CREATE OR REPLACE FUNCTION westbrook_guard_risk_observation_verification() RETURNS trigger AS $fn$
DECLARE source_kind varchar(16);
DECLARE recorder bigint;
BEGIN
    IF TG_OP <> 'INSERT' THEN
        RAISE EXCEPTION 'Risk observation verification records are append-only';
    END IF;
    SELECT source_type, recorded_by INTO source_kind, recorder FROM risk_observations WHERE id = NEW.risk_observation_id;
    IF source_kind NOT IN ('system', 'external') OR recorder = NEW.verified_by
        OR NOT EXISTS (SELECT 1 FROM risk_observations WHERE id = NEW.risk_observation_id AND source_reference IS NOT NULL AND length(trim(source_reference)) > 0)
        OR length(trim(COALESCE(NEW.verification_note, ''))) < 8 THEN
        RAISE EXCEPTION 'Only an independent reviewer may verify a system or external observation with a reason';
    END IF;
    RETURN NEW;
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_risk_observation_verification_guard
BEFORE INSERT OR UPDATE OR DELETE ON risk_observation_verifications
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_risk_observation_verification();

SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_risk_observation_verification_guard ON risk_observation_verifications; DROP FUNCTION IF EXISTS westbrook_guard_risk_observation_verification(); DROP TRIGGER IF EXISTS westbrook_risk_observation_guard ON risk_observations; DROP FUNCTION IF EXISTS westbrook_guard_risk_observation(); DROP TRIGGER IF EXISTS westbrook_risk_control_guard ON risk_controls; DROP FUNCTION IF EXISTS westbrook_guard_risk_control();');
        }

        Schema::dropIfExists('risk_observation_verifications');
        Schema::dropIfExists('risk_observations');
        Schema::dropIfExists('risk_controls');
    }
};
