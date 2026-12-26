<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 16)->default('draft');
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->unique(['bank_account_id', 'start_date', 'end_date']);
            $table->index(['bank_account_id', 'status']);
            $table->check('end_date >= start_date');
        });

        Schema::table('statement_lines', function (Blueprint $table): void {
            $table->foreignId('reconciliation_id')->nullable()->constrained('reconciliations')->restrictOnDelete();
            $table->foreignId('matched_journal_line_id')->nullable()->unique()->constrained('journal_lines')->restrictOnDelete();
            $table->foreignId('matched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('matched_at')->nullable();
            $table->text('exclusion_reason')->nullable();
            $table->index(['reconciliation_id', 'status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS westbrook_statement_line_immutable ON statement_lines;
CREATE OR REPLACE FUNCTION westbrook_guard_statement_line_source() RETURNS trigger AS $westbrook$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Imported statement lines cannot be deleted';
    END IF;
    IF ROW(NEW.uuid, NEW.statement_import_id, NEW.line_number, NEW.transaction_date, NEW.value_date, NEW.external_reference, NEW.description, NEW.currency_code, NEW.amount, NEW.row_hash)
       IS DISTINCT FROM
       ROW(OLD.uuid, OLD.statement_import_id, OLD.line_number, OLD.transaction_date, OLD.value_date, OLD.external_reference, OLD.description, OLD.currency_code, OLD.amount, OLD.row_hash) THEN
        RAISE EXCEPTION 'Imported statement source fields are immutable';
    END IF;
    RETURN NEW;
END;
$westbrook$ LANGUAGE plpgsql;
CREATE TRIGGER westbrook_statement_line_immutable BEFORE UPDATE OR DELETE ON statement_lines
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_statement_line_source();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS westbrook_statement_line_immutable ON statement_lines;
DROP FUNCTION IF EXISTS westbrook_guard_statement_line_source();
CREATE TRIGGER westbrook_statement_line_immutable BEFORE UPDATE OR DELETE ON statement_lines
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_imported_statement();
SQL);
        }

        Schema::table('statement_lines', function (Blueprint $table): void {
            $table->dropIndex(['reconciliation_id', 'status']);
            $table->dropConstrainedForeignId('matched_by');
            $table->dropConstrainedForeignId('matched_journal_line_id');
            $table->dropConstrainedForeignId('reconciliation_id');
            $table->dropColumn(['matched_at', 'exclusion_reason']);
        });
        Schema::dropIfExists('reconciliations');
    }
};
