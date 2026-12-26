<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name', 120);
            $table->string('institution_name', 120)->nullable();
            $table->string('masked_reference', 64);
            $table->char('currency_code', 3);
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->foreignId('ledger_account_id')->unique()->constrained('ledger_accounts')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 16)->default('active');
            $table->timestamps();
            $table->index(['status', 'currency_code']);
        });

        Schema::create('statement_imports', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->restrictOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->string('original_filename', 255);
            $table->string('storage_path', 500);
            $table->char('file_sha256', 64);
            $table->unsignedInteger('record_count');
            $table->string('status', 16)->default('imported');
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('imported_at');
            $table->timestamps();
            $table->unique(['bank_account_id', 'file_sha256']);
            $table->index(['bank_account_id', 'period_start', 'period_end']);
        });

        Schema::create('statement_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('statement_import_id')->constrained('statement_imports')->restrictOnDelete();
            $table->unsignedInteger('line_number');
            $table->date('transaction_date');
            $table->date('value_date')->nullable();
            $table->string('external_reference', 120)->nullable();
            $table->string('description', 240);
            $table->char('currency_code', 3);
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->decimal('amount', 24, 8);
            $table->char('row_hash', 64);
            $table->string('status', 16)->default('unmatched');
            $table->timestamps();
            $table->unique(['statement_import_id', 'line_number']);
            $table->index(['transaction_date', 'currency_code', 'status']);
            $table->index(['external_reference']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION westbrook_guard_imported_statement() RETURNS trigger AS $westbrook$
BEGIN
    RAISE EXCEPTION 'Imported bank statement source records are immutable';
END;
$westbrook$ LANGUAGE plpgsql;
CREATE TRIGGER westbrook_statement_import_immutable BEFORE UPDATE OR DELETE ON statement_imports
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_imported_statement();
CREATE TRIGGER westbrook_statement_line_immutable BEFORE UPDATE OR DELETE ON statement_lines
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_imported_statement();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS westbrook_statement_line_immutable ON statement_lines;
DROP TRIGGER IF EXISTS westbrook_statement_import_immutable ON statement_imports;
DROP FUNCTION IF EXISTS westbrook_guard_imported_statement();
SQL);
        }
        Schema::dropIfExists('statement_lines');
        Schema::dropIfExists('statement_imports');
        Schema::dropIfExists('bank_accounts');
    }
};
