<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trader_mandate_assignments', function (Blueprint $table): void {
            $table->foreignId('portfolio_id')->nullable()->after('trading_mandate_id')->constrained('investment_portfolios')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION westbrook_guard_trader_assignment_portfolio() RETURNS trigger AS $fn$
DECLARE portfolio_status varchar(16);
BEGIN
    IF NEW.status = 'active' THEN
        IF NEW.portfolio_id IS NULL THEN
            RAISE EXCEPTION 'An active trader mandate assignment must be bound to an investment portfolio';
        END IF;
        SELECT status INTO portfolio_status
        FROM investment_portfolios
        WHERE id = NEW.portfolio_id
        FOR UPDATE;
        IF portfolio_status IS DISTINCT FROM 'active' THEN
            RAISE EXCEPTION 'An active trader mandate assignment requires an active investment portfolio';
        END IF;
    END IF;
    RETURN NEW;
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trader_assignment_portfolio_guard
BEFORE INSERT OR UPDATE OF status, portfolio_id ON trader_mandate_assignments
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trader_assignment_portfolio();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_trader_assignment_portfolio_guard ON trader_mandate_assignments; DROP FUNCTION IF EXISTS westbrook_guard_trader_assignment_portfolio();');
        }

        Schema::table('trader_mandate_assignments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('portfolio_id');
        });
    }
};
