<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_limits', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('metric_key', 100);
            $table->string('scope_type', 32);
            $table->string('scope_reference', 120)->nullable();
            $table->decimal('threshold_value', 24, 8);
            $table->string('unit', 32);
            $table->char('currency_code', 3)->nullable();
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('rationale', 1000);
            $table->string('policy_reference', 255)->nullable();
            $table->string('status', 16)->default('draft')->index();
            $table->foreignId('revision_of_id')->nullable()->constrained('risk_limits')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->foreignId('retired_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('retired_at')->nullable();
            $table->timestamps();
            $table->unique(['revision_of_id']);
            $table->index(['metric_key', 'scope_type', 'scope_reference', 'status']);
            $table->index(['effective_from', 'effective_to']);
        });

        Schema::create('risk_observations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('metric_key', 100);
            $table->string('scope_type', 32);
            $table->string('scope_reference', 120)->nullable();
            $table->decimal('observed_value', 24, 8)->nullable();
            $table->string('unit', 32)->nullable();
            $table->char('currency_code', 3)->nullable();
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->timestampTz('observed_at');
            $table->string('severity_label', 32);
            $table->string('source_type', 16)->default('manual');
            $table->string('source_reference', 255)->nullable();
            $table->text('description');
            $table->string('status', 16)->default('open')->index();
            $table->string('resolution_note', 1000)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['scope_type', 'scope_reference', 'observed_at']);
            $table->index(['status', 'severity_label']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION westbrook_guard_risk_limit() RETURNS trigger AS $$
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF NEW.status <> 'draft' THEN
            RAISE EXCEPTION 'Risk limits must be inserted as drafts';
        END IF;
        RETURN NEW;
    END IF;

    IF TG_OP = 'DELETE' THEN
        IF OLD.status IN ('approved', 'rejected', 'retired') THEN
            RAISE EXCEPTION 'Approved and retired risk limits cannot be deleted';
        END IF;
        RETURN OLD;
    END IF;

    IF OLD.status IN ('rejected', 'retired') THEN
        RAISE EXCEPTION 'Rejected and retired risk limits are immutable';
    END IF;

    IF OLD.status = 'in_review' AND (
        NEW.metric_key IS DISTINCT FROM OLD.metric_key
        OR NEW.scope_type IS DISTINCT FROM OLD.scope_type
        OR NEW.scope_reference IS DISTINCT FROM OLD.scope_reference
        OR NEW.threshold_value IS DISTINCT FROM OLD.threshold_value
        OR NEW.unit IS DISTINCT FROM OLD.unit
        OR NEW.currency_code IS DISTINCT FROM OLD.currency_code
        OR NEW.effective_from IS DISTINCT FROM OLD.effective_from
        OR NEW.effective_to IS DISTINCT FROM OLD.effective_to
        OR NEW.rationale IS DISTINCT FROM OLD.rationale
        OR NEW.policy_reference IS DISTINCT FROM OLD.policy_reference
        OR NEW.created_by IS DISTINCT FROM OLD.created_by
        OR NEW.revision_of_id IS DISTINCT FROM OLD.revision_of_id
        OR NEW.submitted_at IS DISTINCT FROM OLD.submitted_at
    ) THEN
        RAISE EXCEPTION 'Submitted risk limit terms cannot be changed during review';
    END IF;

    IF OLD.status = 'draft' AND NEW.status = 'in_review' AND NEW.submitted_at IS NULL THEN
        RAISE EXCEPTION 'Submitting a risk limit requires a submission timestamp';
    END IF;

    IF OLD.status = 'approved' THEN
        IF NEW.status <> 'retired'
            OR NEW.metric_key IS DISTINCT FROM OLD.metric_key
            OR NEW.scope_type IS DISTINCT FROM OLD.scope_type
            OR NEW.scope_reference IS DISTINCT FROM OLD.scope_reference
            OR NEW.threshold_value IS DISTINCT FROM OLD.threshold_value
            OR NEW.unit IS DISTINCT FROM OLD.unit
            OR NEW.currency_code IS DISTINCT FROM OLD.currency_code
            OR NEW.effective_from IS DISTINCT FROM OLD.effective_from
            OR NEW.effective_to IS DISTINCT FROM OLD.effective_to
            OR NEW.rationale IS DISTINCT FROM OLD.rationale
            OR NEW.policy_reference IS DISTINCT FROM OLD.policy_reference
            OR NEW.created_by IS DISTINCT FROM OLD.created_by
            OR NEW.submitted_at IS DISTINCT FROM OLD.submitted_at
            OR NEW.revision_of_id IS DISTINCT FROM OLD.revision_of_id
            OR NEW.reviewed_by IS DISTINCT FROM OLD.reviewed_by
            OR NEW.reviewed_at IS DISTINCT FROM OLD.reviewed_at
            OR NEW.review_note IS DISTINCT FROM OLD.review_note
            OR NEW.retired_by IS NULL
            OR NEW.retired_by = OLD.created_by
            OR NEW.retired_at IS NULL THEN
            RAISE EXCEPTION 'Approved risk limit terms are immutable; retire or create a revision';
        END IF;
    END IF;

    IF NEW.status IN ('approved', 'rejected') AND (
        NEW.reviewed_by IS NULL OR NEW.reviewed_at IS NULL OR NEW.submitted_at IS NULL OR NEW.reviewed_by = NEW.created_by
    ) THEN
        RAISE EXCEPTION 'Risk limit approval requires an independent reviewer';
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_risk_limit_guard
BEFORE INSERT OR UPDATE OR DELETE ON risk_limits
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_risk_limit();

CREATE OR REPLACE FUNCTION westbrook_guard_risk_observation() RETURNS trigger AS $risk_obs$
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF NEW.source_type <> 'manual' OR NEW.status <> 'open' THEN
            RAISE EXCEPTION 'Risk observations must be inserted as open manual records';
        END IF;
        RETURN NEW;
    END IF;

    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Risk observations are retained and cannot be deleted';
    END IF;

    IF OLD.status IN ('resolved', 'dismissed') THEN
        RAISE EXCEPTION 'Resolved and dismissed risk observations are immutable';
    END IF;

    IF (OLD.status = 'open' AND NEW.status <> 'under_review')
        OR (OLD.status = 'under_review' AND NEW.status NOT IN ('resolved', 'dismissed')) THEN
        RAISE EXCEPTION 'Invalid risk observation status transition';
    END IF;

    IF NEW.status IN ('resolved', 'dismissed') AND (
        NEW.resolved_by IS NULL OR NEW.resolved_by = OLD.created_by OR NEW.resolved_at IS NULL OR NEW.resolution_note IS NULL
    ) THEN
        RAISE EXCEPTION 'Closing a risk observation requires an independent reviewer and note';
    END IF;

    IF NEW.uuid IS DISTINCT FROM OLD.uuid
        OR NEW.metric_key IS DISTINCT FROM OLD.metric_key
        OR NEW.scope_type IS DISTINCT FROM OLD.scope_type
        OR NEW.scope_reference IS DISTINCT FROM OLD.scope_reference
        OR NEW.observed_value IS DISTINCT FROM OLD.observed_value
        OR NEW.unit IS DISTINCT FROM OLD.unit
        OR NEW.currency_code IS DISTINCT FROM OLD.currency_code
        OR NEW.observed_at IS DISTINCT FROM OLD.observed_at
        OR NEW.severity_label IS DISTINCT FROM OLD.severity_label
        OR NEW.source_type IS DISTINCT FROM OLD.source_type
        OR NEW.source_reference IS DISTINCT FROM OLD.source_reference
        OR NEW.description IS DISTINCT FROM OLD.description
        OR NEW.created_by IS DISTINCT FROM OLD.created_by THEN
        RAISE EXCEPTION 'Risk observation facts are immutable';
    END IF;

    RETURN NEW;
END;
$risk_obs$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_risk_observation_guard
BEFORE INSERT OR UPDATE OR DELETE ON risk_observations
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_risk_observation();
SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS westbrook_risk_observation_guard ON risk_observations;
DROP FUNCTION IF EXISTS westbrook_guard_risk_observation();
DROP TRIGGER IF EXISTS westbrook_risk_limit_guard ON risk_limits;
DROP FUNCTION IF EXISTS westbrook_guard_risk_limit();
SQL);
        }

        Schema::dropIfExists('risk_observations');
        Schema::dropIfExists('risk_limits');
    }
};
