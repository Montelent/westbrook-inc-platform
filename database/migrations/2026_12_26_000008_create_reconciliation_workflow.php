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
            DB::statement('ALTER TABLE reconciliations ADD CONSTRAINT westbrook_reconciliation_date_check CHECK (end_date >= start_date)');
            DB::statement("ALTER TABLE statement_lines ADD CONSTRAINT westbrook_statement_line_status_check CHECK (status IN ('unmatched', 'matched', 'excluded'))");
            DB::statement("ALTER TABLE statement_lines ADD CONSTRAINT westbrook_statement_line_match_state_check CHECK ((status = 'matched' AND matched_journal_line_id IS NOT NULL AND matched_by IS NOT NULL AND matched_at IS NOT NULL AND exclusion_reason IS NULL) OR (status = 'excluded' AND matched_journal_line_id IS NULL AND matched_by IS NOT NULL AND matched_at IS NOT NULL AND exclusion_reason IS NOT NULL AND length(trim(exclusion_reason)) >= 8) OR (status = 'unmatched' AND matched_journal_line_id IS NULL AND matched_by IS NULL AND matched_at IS NULL AND exclusion_reason IS NULL))");
            DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS westbrook_statement_line_immutable ON statement_lines;
CREATE OR REPLACE FUNCTION westbrook_guard_statement_line_source() RETURNS trigger AS $lineguard$
DECLARE reconciliation_status varchar(16);
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Imported statement lines cannot be deleted';
    END IF;
    IF ROW(NEW.uuid, NEW.statement_import_id, NEW.line_number, NEW.transaction_date, NEW.value_date, NEW.external_reference, NEW.description, NEW.currency_code, NEW.amount, NEW.row_hash)
       IS DISTINCT FROM
       ROW(OLD.uuid, OLD.statement_import_id, OLD.line_number, OLD.transaction_date, OLD.value_date, OLD.external_reference, OLD.description, OLD.currency_code, OLD.amount, OLD.row_hash) THEN
        RAISE EXCEPTION 'Imported statement source fields are immutable';
    END IF;
    IF OLD.reconciliation_id IS NOT NULL AND NEW.reconciliation_id IS DISTINCT FROM OLD.reconciliation_id THEN
        RAISE EXCEPTION 'A statement line cannot be moved to another reconciliation';
    END IF;
    IF NEW.reconciliation_id IS NULL THEN
        RAISE EXCEPTION 'Statement line metadata can only change within a reconciliation';
    END IF;
    IF OLD.reconciliation_id IS NOT NULL THEN
        SELECT status INTO reconciliation_status FROM reconciliations WHERE id = OLD.reconciliation_id FOR UPDATE;
        IF reconciliation_status <> 'draft' THEN
            RAISE EXCEPTION 'Statement lines are locked after reconciliation submission';
        END IF;
    END IF;
    SELECT status INTO reconciliation_status FROM reconciliations WHERE id = NEW.reconciliation_id FOR UPDATE;
    IF reconciliation_status <> 'draft' THEN
        RAISE EXCEPTION 'Statement lines can only change in a draft reconciliation';
    END IF;
    RETURN NEW;
END;
$lineguard$ LANGUAGE plpgsql;
CREATE TRIGGER westbrook_statement_line_immutable BEFORE UPDATE OR DELETE ON statement_lines
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_statement_line_source();

CREATE OR REPLACE FUNCTION westbrook_guard_reconciliation() RETURNS trigger AS $reconguard$
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF NEW.status <> 'draft' OR NEW.prepared_by IS NULL THEN
            RAISE EXCEPTION 'Reconciliations must be created as drafts with a preparer';
        END IF;
        RETURN NEW;
    END IF;
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Reconciliation records cannot be deleted';
    END IF;
    IF OLD.status = 'approved' THEN
        RAISE EXCEPTION 'Approved reconciliations are immutable';
    END IF;
    IF OLD.status = NEW.status THEN
        RAISE EXCEPTION 'Reconciliation updates must be valid state transitions';
    END IF;
    IF ROW(NEW.uuid, NEW.bank_account_id, NEW.start_date, NEW.end_date, NEW.prepared_by)
       IS DISTINCT FROM
       ROW(OLD.uuid, OLD.bank_account_id, OLD.start_date, OLD.end_date, OLD.prepared_by) THEN
        RAISE EXCEPTION 'Reconciliation identity and scope are immutable';
    END IF;
    IF NEW.status NOT IN ('draft', 'in_review', 'approved') THEN
        RAISE EXCEPTION 'Invalid reconciliation status';
    END IF;
    IF NEW.status = 'in_review' AND OLD.status = 'draft' THEN
        IF NEW.submitted_at IS NULL OR NEW.reviewed_by IS NOT NULL OR NEW.reviewed_at IS NOT NULL OR NEW.review_note IS NOT NULL OR NOT EXISTS (SELECT 1 FROM statement_lines WHERE reconciliation_id = NEW.id) OR EXISTS (SELECT 1 FROM statement_lines WHERE reconciliation_id = NEW.id AND status = 'unmatched') THEN
            RAISE EXCEPTION 'Reconciliation submission requires all statement lines to be resolved';
        END IF;
    END IF;
    IF NEW.status = 'approved' THEN
        IF OLD.status <> 'in_review' OR NEW.reviewed_by IS NULL OR NEW.reviewed_by = NEW.prepared_by OR NEW.reviewed_at IS NULL OR NEW.review_note IS NULL OR length(trim(NEW.review_note)) < 8 THEN
            RAISE EXCEPTION 'Approval requires independent review and a reason';
        END IF;
        IF EXISTS (SELECT 1 FROM statement_lines WHERE reconciliation_id = NEW.id AND status = 'unmatched') THEN
            RAISE EXCEPTION 'Reconciliation cannot be approved with unresolved lines';
        END IF;
    END IF;
    IF OLD.status = 'in_review' AND NEW.status = 'draft' THEN
        IF NEW.reviewed_by IS NULL OR NEW.reviewed_by = NEW.prepared_by OR NEW.reviewed_at IS NULL OR NEW.review_note IS NULL OR length(trim(NEW.review_note)) < 8 THEN
            RAISE EXCEPTION 'Returning a reconciliation requires independent review and a reason';
        END IF;
    END IF;
    IF NOT ((OLD.status = 'draft' AND NEW.status = 'in_review') OR (OLD.status = 'in_review' AND NEW.status IN ('approved', 'draft'))) THEN
        RAISE EXCEPTION 'Invalid reconciliation state transition';
    END IF;
    RETURN NEW;
END;
$reconguard$ LANGUAGE plpgsql;
CREATE TRIGGER westbrook_reconciliation_guard BEFORE INSERT OR UPDATE OR DELETE ON reconciliations
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_reconciliation();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS westbrook_reconciliation_guard ON reconciliations;
ALTER TABLE reconciliations DROP CONSTRAINT IF EXISTS westbrook_reconciliation_date_check;
ALTER TABLE statement_lines DROP CONSTRAINT IF EXISTS westbrook_statement_line_match_state_check;
ALTER TABLE statement_lines DROP CONSTRAINT IF EXISTS westbrook_statement_line_status_check;
DROP FUNCTION IF EXISTS westbrook_guard_reconciliation();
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
