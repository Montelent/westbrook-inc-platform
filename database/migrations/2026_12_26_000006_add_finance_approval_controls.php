<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->string('approval_status', 16)->default('not_required')->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('submitted_for_approval_at')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->string('approval_note', 500)->nullable();
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION westbrook_guard_posted_journal() RETURNS trigger AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN
        IF OLD.status = 'posted' THEN RAISE EXCEPTION 'Posted journal entries cannot be deleted'; END IF;
        RETURN OLD;
    END IF;
    IF OLD.status = 'posted' THEN RAISE EXCEPTION 'Posted journal entries are immutable'; END IF;
    IF NEW.status = 'posted' AND (NEW.approval_status <> 'approved' OR NEW.approved_by IS NULL OR NEW.approved_by = NEW.created_by) THEN
        RAISE EXCEPTION 'Journal posting requires approval by a different user';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER westbrook_journal_entry_immutable BEFORE UPDATE OR DELETE ON journal_entries
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_posted_journal();

CREATE OR REPLACE FUNCTION westbrook_guard_posted_journal_line() RETURNS trigger AS $$
DECLARE parent_status varchar(16);
BEGIN
    IF TG_OP = 'DELETE' OR TG_OP = 'UPDATE' THEN
        SELECT status INTO parent_status FROM journal_entries WHERE id = OLD.journal_entry_id FOR UPDATE;
        IF parent_status = 'posted' THEN RAISE EXCEPTION 'Lines belonging to posted journal entries are immutable'; END IF;
    END IF;
    IF TG_OP = 'INSERT' OR TG_OP = 'UPDATE' THEN
        SELECT status INTO parent_status FROM journal_entries WHERE id = NEW.journal_entry_id FOR UPDATE;
        IF parent_status = 'posted' THEN RAISE EXCEPTION 'Lines belonging to posted journal entries are immutable'; END IF;
    END IF;
    IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER westbrook_journal_line_immutable BEFORE INSERT OR UPDATE OR DELETE ON journal_lines
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_posted_journal_line();

CREATE OR REPLACE FUNCTION westbrook_guard_audit_log() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'Audit records are append-only';
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER westbrook_audit_log_immutable BEFORE UPDATE OR DELETE ON audit_logs
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_audit_log();

ALTER TABLE ledger_periods ADD CONSTRAINT westbrook_ledger_periods_no_overlap
EXCLUDE USING gist (daterange(starts_on, ends_on, '[]') WITH &&);
SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE ledger_periods DROP CONSTRAINT IF EXISTS westbrook_ledger_periods_no_overlap;
DROP TRIGGER IF EXISTS westbrook_audit_log_immutable ON audit_logs;
DROP FUNCTION IF EXISTS westbrook_guard_audit_log();
DROP TRIGGER IF EXISTS westbrook_journal_line_immutable ON journal_lines;
DROP FUNCTION IF EXISTS westbrook_guard_posted_journal_line();
DROP TRIGGER IF EXISTS westbrook_journal_entry_immutable ON journal_entries;
DROP FUNCTION IF EXISTS westbrook_guard_posted_journal();
SQL);
        }
        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropIndex(['approval_status']);
            $table->dropColumn(['approval_status', 'submitted_for_approval_at', 'approved_at', 'approval_note']);
        });
    }
};
