<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compliance_cases', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('case_code', 40)->unique();
            $table->string('category', 32);
            $table->string('subject_type', 24);
            $table->string('subject_reference', 120);
            $table->string('title', 180);
            $table->string('summary', 2000);
            $table->string('severity', 16);
            $table->string('status', 24)->default('open');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('assigned_at')->nullable();
            $table->string('assignment_note', 500)->nullable();
            $table->foreignId('status_changed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('status_changed_at')->nullable();
            $table->string('status_change_note', 500)->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('closed_at')->nullable();
            $table->string('closure_note', 500)->nullable();
            $table->timestampsTz();
            $table->index(['status', 'severity', 'created_at']);
            $table->index(['category', 'status']);
            $table->index(['assigned_to', 'status']);
            $table->index(['subject_type', 'subject_reference']);
        });

        Schema::create('compliance_case_notes', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('compliance_case_id')->constrained('compliance_cases')->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->string('note_type', 24)->default('internal');
            $table->string('body', 2000);
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['compliance_case_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE compliance_cases
    ADD CONSTRAINT westbrook_compliance_case_category CHECK (category IN ('kyc_review','aml_review','sanctions_screening','complaint','transaction_review','operational','regulatory','other')),
    ADD CONSTRAINT westbrook_compliance_case_subject CHECK (subject_type IN ('investor','trader','staff','transaction','portfolio','platform','other')),
    ADD CONSTRAINT westbrook_compliance_case_severity CHECK (severity IN ('low','medium','high','critical')),
    ADD CONSTRAINT westbrook_compliance_case_status CHECK (status IN ('open','in_review','awaiting_information','resolved','closed'));

CREATE OR REPLACE FUNCTION westbrook_guard_compliance_case() RETURNS trigger AS $fn$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Compliance cases are retained for audit and cannot be deleted';
    END IF;
    IF TG_OP = 'INSERT' THEN
        IF NEW.status <> 'open' OR NEW.closed_by IS NOT NULL OR NEW.closed_at IS NOT NULL THEN
            RAISE EXCEPTION 'Compliance cases must begin open and cannot be closed on creation';
        END IF;
        RETURN NEW;
    END IF;

    IF OLD.status <> 'closed' AND NEW.status = OLD.status
       AND NEW.assigned_to IS NOT NULL
       AND NEW.assigned_by IS NOT NULL AND NEW.assigned_at IS NOT NULL
       AND length(trim(COALESCE(NEW.assignment_note, ''))) >= 8
       AND EXISTS (SELECT 1 FROM users WHERE id = NEW.assigned_to AND status = 'active')
       AND (to_jsonb(NEW) - ARRAY['assigned_to','assigned_by','assigned_at','assignment_note','updated_at'])
         = (to_jsonb(OLD) - ARRAY['assigned_to','assigned_by','assigned_at','assignment_note','updated_at']) THEN
        RETURN NEW;
    END IF;

    IF OLD.status IN ('open','in_review','awaiting_information')
       AND NEW.status IN ('in_review','awaiting_information','resolved')
       AND ((OLD.status = 'open' AND NEW.status = 'in_review')
         OR (OLD.status = 'in_review' AND NEW.status IN ('awaiting_information','resolved'))
         OR (OLD.status = 'awaiting_information' AND NEW.status IN ('in_review','resolved')))
       AND NEW.status_changed_by IS NOT NULL AND NEW.status_changed_by = OLD.assigned_to AND OLD.assigned_to IS NOT NULL
       AND NEW.status_changed_at IS NOT NULL
       AND length(trim(COALESCE(NEW.status_change_note, ''))) >= 8
       AND (to_jsonb(NEW) - ARRAY['status','status_changed_by','status_changed_at','status_change_note','updated_at'])
         = (to_jsonb(OLD) - ARRAY['status','status_changed_by','status_changed_at','status_change_note','updated_at']) THEN
        RETURN NEW;
    END IF;

    IF OLD.status = 'resolved' AND NEW.status = 'closed'
       AND NEW.closed_by IS NOT NULL
       AND NEW.closed_by <> OLD.created_by
       AND (OLD.assigned_to IS NULL OR NEW.closed_by <> OLD.assigned_to)
       AND NEW.closed_at IS NOT NULL
       AND length(trim(COALESCE(NEW.closure_note, ''))) >= 8
       AND (to_jsonb(NEW) - ARRAY['status','closed_by','closed_at','closure_note','updated_at'])
         = (to_jsonb(OLD) - ARRAY['status','closed_by','closed_at','closure_note','updated_at']) THEN
        RETURN NEW;
    END IF;

    RAISE EXCEPTION 'Compliance cases may only change through controlled workflow transitions';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_compliance_case_guard
BEFORE INSERT OR UPDATE OR DELETE ON compliance_cases
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_compliance_case();

CREATE OR REPLACE FUNCTION westbrook_guard_compliance_case_note() RETURNS trigger AS $fn$
DECLARE case_status varchar(24);
BEGIN
    IF TG_OP <> 'INSERT' THEN
        RAISE EXCEPTION 'Compliance case notes are append-only and cannot be changed or deleted';
    END IF;
    SELECT status INTO case_status FROM compliance_cases WHERE id = NEW.compliance_case_id FOR SHARE;
    IF case_status IS NULL OR case_status = 'closed' OR NOT EXISTS (SELECT 1 FROM users WHERE id = NEW.author_id AND status = 'active') THEN
        RAISE EXCEPTION 'Notes cannot be added to a missing or closed compliance case';
    END IF;
    IF NEW.note_type <> 'internal' OR length(trim(NEW.body)) < 8 THEN
        RAISE EXCEPTION 'Compliance notes must be internal and contain a meaningful note';
    END IF;
    RETURN NEW;
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_compliance_case_note_guard
BEFORE INSERT OR UPDATE OR DELETE ON compliance_case_notes
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_compliance_case_note();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_compliance_case_note_guard ON compliance_case_notes; DROP FUNCTION IF EXISTS westbrook_guard_compliance_case_note(); DROP TRIGGER IF EXISTS westbrook_compliance_case_guard ON compliance_cases; DROP FUNCTION IF EXISTS westbrook_guard_compliance_case();');
        }
        Schema::dropIfExists('compliance_case_notes');
        Schema::dropIfExists('compliance_cases');
    }
};
