<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investor_organisation_access_reviews', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organisation_membership_id')->constrained('investor_organisation_memberships')->restrictOnDelete();
            $table->string('cycle_key', 7);
            $table->string('decision', 12);
            $table->string('note', 500);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
            $table->unique(['organisation_membership_id','cycle_key']);
            $table->index(['cycle_key','decision']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE investor_organisation_access_reviews
    ADD CONSTRAINT westbrook_investor_org_access_cycle CHECK (cycle_key ~ '^[0-9]{4}-H[12]$'),
    ADD CONSTRAINT westbrook_investor_org_access_decision CHECK (decision IN ('retain','revoke')),
    ADD CONSTRAINT westbrook_investor_org_access_note CHECK (length(trim(note)) >= 8);

CREATE OR REPLACE FUNCTION westbrook_guard_investor_org_access_review() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Organisation access review records are immutable';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_investor_org_access_review_guard
BEFORE UPDATE OR DELETE ON investor_organisation_access_reviews
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_investor_org_access_review();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_investor_org_access_review_guard ON investor_organisation_access_reviews; DROP FUNCTION IF EXISTS westbrook_guard_investor_org_access_review();');
        }
        Schema::dropIfExists('investor_organisation_access_reviews');
    }
};
