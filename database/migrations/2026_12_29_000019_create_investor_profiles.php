<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investor_profiles', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('investor_code', 40)->unique();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('investor_type', 20);
            $table->string('legal_name', 180);
            $table->string('organisation_name', 180)->nullable();
            $table->char('country_code', 2);
            $table->string('contact_phone', 32);
            $table->string('status', 20)->default('draft');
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
            $table->index(['country_code', 'status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE investor_profiles
    ADD CONSTRAINT westbrook_investor_profile_type CHECK (investor_type IN ('individual','institutional')),
    ADD CONSTRAINT westbrook_investor_profile_status CHECK (status IN ('draft','in_review','approved','rejected','suspended')),
    ADD CONSTRAINT westbrook_investor_profile_country CHECK (country_code ~ '^[A-Z]{2}$'),
    ADD CONSTRAINT westbrook_investor_profile_phone CHECK (length(trim(contact_phone)) >= 7);

CREATE OR REPLACE FUNCTION westbrook_guard_investor_profile() RETURNS trigger AS $fn$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Investor profiles are retained for audit and cannot be deleted';
    END IF;
    IF TG_OP = 'INSERT' THEN
        IF NEW.status <> 'draft' OR NEW.submitted_at IS NOT NULL OR NEW.reviewed_by IS NOT NULL OR NEW.suspended_by IS NOT NULL THEN
            RAISE EXCEPTION 'Investor profiles must begin as clean drafts';
        END IF;
        RETURN NEW;
    END IF;

    IF OLD.status = 'draft' AND NEW.status = 'draft'
       AND NEW.updated_by = OLD.user_id
       AND length(trim(COALESCE(NEW.update_note, ''))) >= 8
       AND (to_jsonb(NEW) - ARRAY['investor_type','legal_name','organisation_name','country_code','contact_phone','updated_by','update_note','updated_at'])
         = (to_jsonb(OLD) - ARRAY['investor_type','legal_name','organisation_name','country_code','contact_phone','updated_by','update_note','updated_at']) THEN
        RETURN NEW;
    END IF;

    IF OLD.status = 'draft' AND NEW.status = 'in_review'
       AND NEW.submitted_at IS NOT NULL
       AND (to_jsonb(NEW) - ARRAY['status','submitted_at','updated_at'])
         = (to_jsonb(OLD) - ARRAY['status','submitted_at','updated_at']) THEN
        RETURN NEW;
    END IF;

    IF OLD.status = 'rejected' AND NEW.status = 'draft'
       AND NEW.updated_by = OLD.user_id
       AND length(trim(COALESCE(NEW.update_note, ''))) >= 8
       AND NEW.uuid = OLD.uuid AND NEW.investor_code = OLD.investor_code AND NEW.user_id = OLD.user_id
       AND (to_jsonb(NEW) - ARRAY['status','investor_type','legal_name','organisation_name','country_code','contact_phone','updated_by','update_note','updated_at'])
         = (to_jsonb(OLD) - ARRAY['status','investor_type','legal_name','organisation_name','country_code','contact_phone','updated_by','update_note','updated_at']) THEN
        RETURN NEW;
    END IF;

    IF OLD.status = 'in_review' AND NEW.status IN ('approved','rejected')
       AND NEW.reviewed_by IS NOT NULL AND NEW.reviewed_by <> OLD.user_id
       AND NEW.reviewed_at IS NOT NULL AND length(trim(COALESCE(NEW.review_note, ''))) >= 8
       AND (to_jsonb(NEW) - ARRAY['status','reviewed_by','reviewed_at','review_note','updated_at'])
         = (to_jsonb(OLD) - ARRAY['status','reviewed_by','reviewed_at','review_note','updated_at']) THEN
        RETURN NEW;
    END IF;

    IF OLD.status = 'approved' AND NEW.status = 'suspended'
       AND NEW.suspended_by IS NOT NULL AND NEW.suspended_by <> OLD.user_id
       AND NEW.suspended_at IS NOT NULL AND length(trim(COALESCE(NEW.suspension_reason, ''))) >= 8
       AND (to_jsonb(NEW) - ARRAY['status','suspended_by','suspended_at','suspension_reason','updated_at'])
         = (to_jsonb(OLD) - ARRAY['status','suspended_by','suspended_at','suspension_reason','updated_at']) THEN
        RETURN NEW;
    END IF;

    RAISE EXCEPTION 'Investor profiles may only change through controlled workflow transitions';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_investor_profile_guard
BEFORE INSERT OR UPDATE OR DELETE ON investor_profiles
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_investor_profile();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_investor_profile_guard ON investor_profiles; DROP FUNCTION IF EXISTS westbrook_guard_investor_profile();');
        }

        Schema::dropIfExists('investor_profiles');
    }
};
