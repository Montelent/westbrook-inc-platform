<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trader_profiles', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('trader_code', 40)->unique();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('specialization', 120);
            $table->string('experience_summary', 1000);
            $table->string('strategy_description', 1000);
            $table->string('status', 16)->default('draft');
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('update_note', 500)->nullable();
            $table->foreignId('suspended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('suspended_at')->nullable();
            $table->string('suspension_reason', 500)->nullable();
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
        });

        Schema::create('trading_mandates', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('mandate_code', 80)->unique();
            $table->string('name', 160);
            $table->string('description', 1000);
            $table->string('strategy_reference', 160)->nullable();
            $table->json('permitted_instruments');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('status', 16)->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('update_note', 500)->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->foreignId('retired_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('retired_at')->nullable();
            $table->string('retirement_reason', 500)->nullable();
            $table->timestampsTz();
            $table->index(['status', 'effective_from', 'effective_to']);
        });

        Schema::create('trader_mandate_assignments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('trader_profile_id')->constrained('trader_profiles')->restrictOnDelete();
            $table->foreignId('trading_mandate_id')->constrained('trading_mandates')->restrictOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('status', 16)->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('update_note', 500)->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('revoked_at')->nullable();
            $table->string('revocation_reason', 500)->nullable();
            $table->timestampsTz();
            $table->unique(['trader_profile_id', 'trading_mandate_id', 'effective_from']);
            $table->index(['trader_profile_id', 'status', 'effective_from', 'effective_to']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE trader_profiles
    ADD CONSTRAINT westbrook_trader_profile_status CHECK (status IN ('draft', 'in_review', 'approved', 'rejected', 'suspended'));

ALTER TABLE trading_mandates
    ADD CONSTRAINT westbrook_trading_mandate_status CHECK (status IN ('draft', 'in_review', 'approved', 'rejected', 'retired')),
    ADD CONSTRAINT westbrook_trading_mandate_dates CHECK (effective_to IS NULL OR effective_to >= effective_from);

ALTER TABLE trader_mandate_assignments
    ADD CONSTRAINT westbrook_trader_assignment_status CHECK (status IN ('draft', 'in_review', 'active', 'rejected', 'revoked')),
    ADD CONSTRAINT westbrook_trader_assignment_dates CHECK (effective_to IS NULL OR effective_to >= effective_from);

CREATE OR REPLACE FUNCTION westbrook_guard_trader_profile() RETURNS trigger AS $fn$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Trader profiles are retained for audit and cannot be deleted';
    END IF;
    IF TG_OP = 'INSERT' THEN
        IF NEW.status <> 'draft' THEN RAISE EXCEPTION 'Trader profiles must begin as drafts'; END IF;
        RETURN NEW;
    END IF;
    IF OLD.status = 'draft' AND NEW.status = 'draft'
        AND NEW.updated_by = OLD.user_id AND length(trim(COALESCE(NEW.update_note, ''))) >= 8
        AND NEW.uuid = OLD.uuid AND NEW.trader_code = OLD.trader_code AND NEW.user_id = OLD.user_id
        AND (to_jsonb(NEW) - ARRAY['specialization', 'experience_summary', 'strategy_description', 'updated_by', 'update_note', 'updated_at']) = (to_jsonb(OLD) - ARRAY['specialization', 'experience_summary', 'strategy_description', 'updated_by', 'update_note', 'updated_at']) THEN
        RETURN NEW;
    END IF;
    IF OLD.status = 'draft' AND NEW.status = 'in_review'
        AND NEW.submitted_at IS NOT NULL
        AND (to_jsonb(NEW) - ARRAY['status', 'submitted_at', 'updated_at']) = (to_jsonb(OLD) - ARRAY['status', 'submitted_at', 'updated_at']) THEN
        RETURN NEW;
    END IF;
    IF OLD.status = 'rejected' AND NEW.status = 'draft'
        AND NEW.updated_by = OLD.user_id AND length(trim(COALESCE(NEW.update_note, ''))) >= 8
        AND NEW.uuid = OLD.uuid AND NEW.trader_code = OLD.trader_code AND NEW.user_id = OLD.user_id
        AND (to_jsonb(NEW) - ARRAY['status', 'specialization', 'experience_summary', 'strategy_description', 'updated_by', 'update_note', 'updated_at']) = (to_jsonb(OLD) - ARRAY['status', 'specialization', 'experience_summary', 'strategy_description', 'updated_by', 'update_note', 'updated_at']) THEN
        RETURN NEW;
    END IF;
    IF OLD.status = 'in_review' AND NEW.status IN ('approved', 'rejected')
        AND NEW.reviewed_by IS NOT NULL AND NEW.reviewed_by <> OLD.user_id
        AND NEW.reviewed_at IS NOT NULL AND length(trim(COALESCE(NEW.review_note, ''))) >= 8
        AND (to_jsonb(NEW) - ARRAY['status', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_at']) = (to_jsonb(OLD) - ARRAY['status', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_at']) THEN
        RETURN NEW;
    END IF;
    IF OLD.status = 'approved' AND NEW.status = 'suspended'
        AND NEW.suspended_by IS NOT NULL AND NEW.suspended_by <> OLD.user_id
        AND NEW.suspended_at IS NOT NULL AND length(trim(COALESCE(NEW.suspension_reason, ''))) >= 8
        AND (to_jsonb(NEW) - ARRAY['status', 'suspended_by', 'suspended_at', 'suspension_reason', 'updated_at']) = (to_jsonb(OLD) - ARRAY['status', 'suspended_by', 'suspended_at', 'suspension_reason', 'updated_at']) THEN
        RETURN NEW;
    END IF;
    RAISE EXCEPTION 'Trader profiles may only change through controlled workflow transitions';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trader_profile_guard
BEFORE INSERT OR UPDATE OR DELETE ON trader_profiles
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trader_profile();

CREATE OR REPLACE FUNCTION westbrook_guard_trading_mandate() RETURNS trigger AS $fn$
BEGIN
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Trading mandates cannot be deleted'; END IF;
    IF TG_OP = 'INSERT' THEN
        IF NEW.status <> 'draft' THEN RAISE EXCEPTION 'Trading mandates must begin as drafts'; END IF;
        RETURN NEW;
    END IF;
    IF OLD.status = 'draft' AND NEW.status = 'draft'
        AND NEW.updated_by = OLD.created_by AND length(trim(COALESCE(NEW.update_note, ''))) >= 8
        AND NEW.uuid = OLD.uuid AND NEW.mandate_code = OLD.mandate_code AND NEW.created_by = OLD.created_by
        AND (to_jsonb(NEW) - ARRAY['name', 'description', 'strategy_reference', 'permitted_instruments', 'effective_from', 'effective_to', 'updated_by', 'update_note', 'updated_at']) = (to_jsonb(OLD) - ARRAY['name', 'description', 'strategy_reference', 'permitted_instruments', 'effective_from', 'effective_to', 'updated_by', 'update_note', 'updated_at']) THEN
        RETURN NEW;
    END IF;
    IF OLD.status = 'draft' AND NEW.status = 'in_review' AND NEW.submitted_at IS NOT NULL
        AND (to_jsonb(NEW) - ARRAY['status', 'submitted_at', 'updated_at']) = (to_jsonb(OLD) - ARRAY['status', 'submitted_at', 'updated_at']) THEN
        RETURN NEW;
    END IF;
    IF OLD.status = 'in_review' AND NEW.status IN ('approved', 'rejected')
        AND NEW.reviewed_by IS NOT NULL AND NEW.reviewed_by <> OLD.created_by
        AND NEW.reviewed_at IS NOT NULL AND length(trim(COALESCE(NEW.review_note, ''))) >= 8
        AND (to_jsonb(NEW) - ARRAY['status', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_at']) = (to_jsonb(OLD) - ARRAY['status', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_at']) THEN
        RETURN NEW;
    END IF;
    IF OLD.status = 'approved' AND NEW.status = 'retired'
        AND NEW.retired_by IS NOT NULL AND NEW.retired_by <> OLD.created_by
        AND NEW.retired_at IS NOT NULL AND length(trim(COALESCE(NEW.retirement_reason, ''))) >= 8
        AND NOT EXISTS (SELECT 1 FROM trader_mandate_assignments WHERE trading_mandate_id = OLD.id AND status = 'active')
        AND (to_jsonb(NEW) - ARRAY['status', 'retired_by', 'retired_at', 'retirement_reason', 'updated_at']) = (to_jsonb(OLD) - ARRAY['status', 'retired_by', 'retired_at', 'retirement_reason', 'updated_at']) THEN
        RETURN NEW;
    END IF;
    RAISE EXCEPTION 'Trading mandates may only change through controlled workflow transitions';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trading_mandate_guard
BEFORE INSERT OR UPDATE OR DELETE ON trading_mandates
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trading_mandate();

CREATE OR REPLACE FUNCTION westbrook_guard_trader_assignment() RETURNS trigger AS $fn$
DECLARE profile_status varchar(16);
DECLARE mandate_row trading_mandates%ROWTYPE;
BEGIN
    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Trader mandate assignments cannot be deleted'; END IF;
    IF TG_OP = 'INSERT' THEN
        IF NEW.status <> 'draft' THEN RAISE EXCEPTION 'Trader assignments must begin as drafts'; END IF;
        RETURN NEW;
    END IF;
    IF OLD.status = 'draft' AND NEW.status = 'draft'
        AND NEW.updated_by = OLD.created_by AND length(trim(COALESCE(NEW.update_note, ''))) >= 8
        AND NEW.uuid = OLD.uuid AND NEW.created_by = OLD.created_by
        AND (to_jsonb(NEW) - ARRAY['trader_profile_id', 'trading_mandate_id', 'effective_from', 'effective_to', 'updated_by', 'update_note', 'updated_at']) = (to_jsonb(OLD) - ARRAY['trader_profile_id', 'trading_mandate_id', 'effective_from', 'effective_to', 'updated_by', 'update_note', 'updated_at']) THEN
        RETURN NEW;
    END IF;
    IF OLD.status = 'draft' AND NEW.status = 'in_review' AND NEW.submitted_at IS NOT NULL
        AND (to_jsonb(NEW) - ARRAY['status', 'submitted_at', 'updated_at']) = (to_jsonb(OLD) - ARRAY['status', 'submitted_at', 'updated_at']) THEN
        RETURN NEW;
    END IF;
    IF OLD.status = 'in_review' AND NEW.status IN ('active', 'rejected')
        AND NEW.reviewed_by IS NOT NULL AND NEW.reviewed_by <> OLD.created_by
        AND NEW.reviewed_at IS NOT NULL AND length(trim(COALESCE(NEW.review_note, ''))) >= 8
        AND (to_jsonb(NEW) - ARRAY['status', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_at']) = (to_jsonb(OLD) - ARRAY['status', 'reviewed_by', 'reviewed_at', 'review_note', 'updated_at']) THEN
        IF NEW.status = 'active' THEN
            SELECT status INTO profile_status FROM trader_profiles WHERE id = NEW.trader_profile_id FOR UPDATE;
            SELECT * INTO mandate_row FROM trading_mandates WHERE id = NEW.trading_mandate_id FOR UPDATE;
            IF profile_status <> 'approved' OR mandate_row.status <> 'approved'
                OR NEW.effective_from < mandate_row.effective_from
                OR (mandate_row.effective_to IS NOT NULL AND (NEW.effective_to IS NULL OR NEW.effective_to > mandate_row.effective_to))
                OR (NEW.effective_to IS NOT NULL AND NEW.effective_to < NEW.effective_from) THEN
                RAISE EXCEPTION 'Assignment requires an approved trader profile and mandate within mandate effective dates';
            END IF;
            IF EXISTS (
                SELECT 1 FROM trader_mandate_assignments existing
                WHERE existing.trader_profile_id = NEW.trader_profile_id
                    AND existing.trading_mandate_id = NEW.trading_mandate_id
                    AND existing.status = 'active'
                    AND NEW.effective_from <= COALESCE(existing.effective_to, 'infinity'::date)
                    AND existing.effective_from <= COALESCE(NEW.effective_to, 'infinity'::date)
            ) THEN
                RAISE EXCEPTION 'Overlapping active assignments are not allowed';
            END IF;
        END IF;
        RETURN NEW;
    END IF;
    IF OLD.status = 'active' AND NEW.status = 'revoked'
        AND NEW.revoked_by IS NOT NULL AND NEW.revoked_by <> OLD.created_by
        AND NEW.revoked_at IS NOT NULL AND length(trim(COALESCE(NEW.revocation_reason, ''))) >= 8
        AND (to_jsonb(NEW) - ARRAY['status', 'revoked_by', 'revoked_at', 'revocation_reason', 'updated_at']) = (to_jsonb(OLD) - ARRAY['status', 'revoked_by', 'revoked_at', 'revocation_reason', 'updated_at']) THEN
        RETURN NEW;
    END IF;
    RAISE EXCEPTION 'Trader mandate assignments may only change through controlled workflow transitions';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trader_assignment_guard
BEFORE INSERT OR UPDATE OR DELETE ON trader_mandate_assignments
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trader_assignment();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_trader_assignment_guard ON trader_mandate_assignments; DROP FUNCTION IF EXISTS westbrook_guard_trader_assignment(); DROP TRIGGER IF EXISTS westbrook_trading_mandate_guard ON trading_mandates; DROP FUNCTION IF EXISTS westbrook_guard_trading_mandate(); DROP TRIGGER IF EXISTS westbrook_trader_profile_guard ON trader_profiles; DROP FUNCTION IF EXISTS westbrook_guard_trader_profile();');
        }

        Schema::dropIfExists('trader_mandate_assignments');
        Schema::dropIfExists('trading_mandates');
        Schema::dropIfExists('trader_profiles');
    }
};
