<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_financial_items', function (Blueprint $table): void {
            $table->foreignId('revision_of_id')->nullable()->constrained('company_financial_items')->restrictOnDelete();
            $table->unique('revision_of_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION westbrook_guard_company_financial_item_revision() RETURNS trigger AS $fn$
DECLARE
    parent_status varchar(16);
    parent_creator bigint;
BEGIN
    IF NEW.revision_of_id IS NOT NULL THEN
        SELECT status, created_by
        INTO parent_status, parent_creator
        FROM company_financial_items
        WHERE id = NEW.revision_of_id
        FOR UPDATE;

        IF parent_status IS DISTINCT FROM 'rejected'
            OR parent_creator IS DISTINCT FROM NEW.created_by THEN
            RAISE EXCEPTION 'A revision must be created by the original maker from their rejected company financial item';
        END IF;
    END IF;

    RETURN NEW;
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_company_financial_item_revision_guard
BEFORE INSERT ON company_financial_items
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_company_financial_item_revision();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_company_financial_item_revision_guard ON company_financial_items; DROP FUNCTION IF EXISTS westbrook_guard_company_financial_item_revision();');
        }

        Schema::table('company_financial_items', function (Blueprint $table): void {
            $table->dropUnique(['revision_of_id']);
            $table->dropConstrainedForeignId('revision_of_id');
        });
    }
};
