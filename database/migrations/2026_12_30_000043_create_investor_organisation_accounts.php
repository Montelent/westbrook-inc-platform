<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investor_organisation_accounts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('primary_investor_profile_id')->unique()->constrained('investor_profiles')->restrictOnDelete();
            $table->string('organisation_code', 48)->unique();
            $table->string('legal_name', 180);
            $table->char('country_code', 2);
            $table->string('status', 16)->default('in_review');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->foreignId('suspended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('suspended_at')->nullable();
            $table->string('suspension_reason', 500)->nullable();
            $table->timestampsTz();
            $table->index(['status', 'country_code']);
        });

        Schema::create('investor_organisation_memberships', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organisation_account_id')->constrained('investor_organisation_accounts')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('access_role', 24);
            $table->string('status', 16)->default('in_review');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('revoked_at')->nullable();
            $table->string('revocation_reason', 500)->nullable();
            $table->timestampsTz();
            $table->unique(['organisation_account_id', 'user_id']);
            $table->index(['user_id', 'status']);
            $table->index(['organisation_account_id', 'status', 'access_role']);
        });

        Schema::table('investment_portfolios', function (Blueprint $table): void {
            $table->foreignId('organisation_account_id')->nullable()->after('investor_profile_id')
                ->constrained('investor_organisation_accounts')->restrictOnDelete();
            $table->index(['organisation_account_id', 'status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE investor_organisation_accounts
    ADD CONSTRAINT westbrook_investor_org_status CHECK (status IN ('in_review','approved','rejected','suspended')),
    ADD CONSTRAINT westbrook_investor_org_country CHECK (country_code ~ '^[A-Z]{2}$'),
    ADD CONSTRAINT westbrook_investor_org_name CHECK (length(trim(legal_name)) >= 2);

ALTER TABLE investor_organisation_memberships
    ADD CONSTRAINT westbrook_investor_org_member_role CHECK (access_role IN ('owner','administrator','finance_contact','viewer')),
    ADD CONSTRAINT westbrook_investor_org_member_status CHECK (status IN ('in_review','approved','rejected','revoked')),
    ADD CONSTRAINT westbrook_investor_org_member_review CHECK (
        (status = 'in_review' AND reviewed_by IS NULL AND reviewed_at IS NULL)
        OR (status IN ('approved','rejected') AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL)
        OR (status = 'revoked' AND revoked_by IS NOT NULL AND revoked_at IS NOT NULL)
    );

CREATE OR REPLACE FUNCTION westbrook_guard_investor_organisation() RETURNS trigger AS $fn$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Investor organisation accounts are retained for audit';
    END IF;
    IF TG_OP = 'INSERT' THEN
        IF NEW.status <> 'in_review' OR NEW.reviewed_by IS NOT NULL OR NEW.suspended_by IS NOT NULL THEN
            RAISE EXCEPTION 'Investor organisation accounts must begin in review';
        END IF;
        RETURN NEW;
    END IF;
    IF OLD.status = 'in_review' AND NEW.status IN ('approved','rejected')
       AND NEW.reviewed_by IS NOT NULL AND NEW.reviewed_at IS NOT NULL
       AND length(trim(COALESCE(NEW.review_note,''))) >= 8
       AND (to_jsonb(NEW) - ARRAY['status','reviewed_by','reviewed_at','review_note','updated_at'])
         = (to_jsonb(OLD) - ARRAY['status','reviewed_by','reviewed_at','review_note','updated_at']) THEN
        RETURN NEW;
    END IF;
    IF OLD.status = 'approved' AND NEW.status = 'suspended'
       AND NEW.suspended_by IS NOT NULL AND NEW.suspended_at IS NOT NULL
       AND length(trim(COALESCE(NEW.suspension_reason,''))) >= 8
       AND (to_jsonb(NEW) - ARRAY['status','suspended_by','suspended_at','suspension_reason','updated_at'])
         = (to_jsonb(OLD) - ARRAY['status','suspended_by','suspended_at','suspension_reason','updated_at']) THEN
        RETURN NEW;
    END IF;
    RAISE EXCEPTION 'Investor organisation changes require a controlled review transition';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_investor_organisation_guard
BEFORE INSERT OR UPDATE OR DELETE ON investor_organisation_accounts
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_investor_organisation();

CREATE OR REPLACE FUNCTION westbrook_guard_investor_organisation_membership() RETURNS trigger AS $fn$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Investor organisation membership records are retained for audit';
    END IF;
    IF TG_OP = 'INSERT' THEN
        IF NEW.status <> 'in_review' OR NEW.reviewed_by IS NOT NULL OR NEW.revoked_by IS NOT NULL THEN
            RAISE EXCEPTION 'Investor organisation memberships must begin in review';
        END IF;
        RETURN NEW;
    END IF;
    IF OLD.status = 'in_review' AND NEW.status IN ('approved','rejected')
       AND NEW.reviewed_by IS NOT NULL AND NEW.reviewed_at IS NOT NULL
       AND length(trim(COALESCE(NEW.review_note,''))) >= 8
       AND (to_jsonb(NEW) - ARRAY['status','reviewed_by','reviewed_at','review_note','updated_at'])
         = (to_jsonb(OLD) - ARRAY['status','reviewed_by','reviewed_at','review_note','updated_at']) THEN
        RETURN NEW;
    END IF;
    IF OLD.status = 'approved' AND NEW.status = 'revoked'
       AND NEW.revoked_by IS NOT NULL AND NEW.revoked_at IS NOT NULL
       AND length(trim(COALESCE(NEW.revocation_reason,''))) >= 8
       AND (to_jsonb(NEW) - ARRAY['status','revoked_by','revoked_at','revocation_reason','updated_at'])
         = (to_jsonb(OLD) - ARRAY['status','revoked_by','revoked_at','revocation_reason','updated_at']) THEN
        RETURN NEW;
    END IF;
    RAISE EXCEPTION 'Investor organisation membership changes require a controlled review transition';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_investor_organisation_membership_guard
BEFORE INSERT OR UPDATE OR DELETE ON investor_organisation_memberships
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_investor_organisation_membership();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_investor_organisation_membership_guard ON investor_organisation_memberships; DROP FUNCTION IF EXISTS westbrook_guard_investor_organisation_membership(); DROP TRIGGER IF EXISTS westbrook_investor_organisation_guard ON investor_organisation_accounts; DROP FUNCTION IF EXISTS westbrook_guard_investor_organisation();');
        }
        Schema::table('investment_portfolios', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('organisation_account_id');
        });
        Schema::dropIfExists('investor_organisation_memberships');
        Schema::dropIfExists('investor_organisation_accounts');
    }
};
