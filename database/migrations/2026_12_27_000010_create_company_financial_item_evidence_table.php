<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_financial_item_evidence', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_financial_item_id')->constrained('company_financial_items')->restrictOnDelete();
            $table->string('disk', 32);
            $table->string('storage_path', 500)->unique();
            $table->string('original_filename', 180);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->char('sha256', 64);
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');
            $table->index(['company_financial_item_id', 'created_at']);
            $table->unique(['company_financial_item_id', 'sha256']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE company_financial_item_evidence
    ADD CONSTRAINT westbrook_company_evidence_size CHECK (file_size > 0 AND file_size <= 5242880),
    ADD CONSTRAINT westbrook_company_evidence_disk CHECK (disk = 'local');
CREATE OR REPLACE FUNCTION westbrook_guard_company_financial_item_evidence() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'Company financial evidence metadata is append-only';
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER westbrook_company_financial_item_evidence_guard
BEFORE UPDATE OR DELETE ON company_financial_item_evidence
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_company_financial_item_evidence();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_company_financial_item_evidence_guard ON company_financial_item_evidence; DROP FUNCTION IF EXISTS westbrook_guard_company_financial_item_evidence();');
        }

        Schema::dropIfExists('company_financial_item_evidence');
    }
};
