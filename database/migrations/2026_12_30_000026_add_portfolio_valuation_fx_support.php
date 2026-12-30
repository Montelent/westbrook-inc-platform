<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portfolio_valuation_lines', function (Blueprint $table): void {
            $table->foreignId('fx_rate_id')->nullable()->constrained('currency_exchange_rates')->restrictOnDelete();
            $table->decimal('fx_rate', 24, 12)->nullable();
            $table->timestampTz('fx_effective_at')->nullable();
            $table->decimal('converted_market_value_amount', 52, 22)->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
UPDATE portfolio_valuation_lines AS line
SET converted_market_value_amount = line.market_value_amount
FROM portfolio_valuation_runs AS run
WHERE line.valuation_run_id = run.id
  AND line.status = 'valued'
  AND line.quote_currency_code = run.base_currency_code;

ALTER TABLE portfolio_valuation_lines
    DROP CONSTRAINT IF EXISTS westbrook_valuation_line_status,
    ADD CONSTRAINT westbrook_valuation_line_status CHECK (status IN (
        'valued','unreviewed_position','quarantined_position','stale_position',
        'conflicting_position_sources','missing_price','unreviewed_price',
        'quarantined_price','stale_price','currency_mismatch','missing_fx_rate',
        'unverified_fx_rate','rejected_fx_rate','stale_fx_rate','ambiguous_fx_rate'
    ));

ALTER TABLE portfolio_valuation_lines
    DROP CONSTRAINT IF EXISTS westbrook_valuation_line_amount,
    ADD CONSTRAINT westbrook_valuation_line_amount CHECK (
        (
            status = 'valued'
            AND unit_price > 0
            AND quote_currency_code IS NOT NULL
            AND market_value_amount >= 0
            AND converted_market_value_amount >= 0
            AND market_observation_id IS NOT NULL
            AND (
                (fx_rate_id IS NULL AND fx_rate IS NULL AND fx_effective_at IS NULL)
                OR (fx_rate_id IS NOT NULL AND fx_rate > 0 AND fx_effective_at IS NOT NULL)
            )
        )
        OR (
            status <> 'valued'
            AND market_value_amount IS NULL
            AND converted_market_value_amount IS NULL
        )
    );
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE portfolio_valuation_lines
    DROP CONSTRAINT IF EXISTS westbrook_valuation_line_status;
UPDATE portfolio_valuation_lines
SET status = 'currency_mismatch'
WHERE status IN ('missing_fx_rate','unverified_fx_rate','rejected_fx_rate','stale_fx_rate','ambiguous_fx_rate');
ALTER TABLE portfolio_valuation_lines
    ADD CONSTRAINT westbrook_valuation_line_status CHECK (status IN (
        'valued','unreviewed_position','quarantined_position','stale_position',
        'conflicting_position_sources','missing_price','unreviewed_price',
        'quarantined_price','stale_price','currency_mismatch'
    ));

ALTER TABLE portfolio_valuation_lines
    DROP CONSTRAINT IF EXISTS westbrook_valuation_line_amount,
    ADD CONSTRAINT westbrook_valuation_line_amount CHECK (
        (status = 'valued' AND unit_price > 0 AND quote_currency_code IS NOT NULL AND market_value_amount >= 0 AND market_observation_id IS NOT NULL)
        OR (status <> 'valued' AND market_value_amount IS NULL)
    );
SQL);
        }

        Schema::table('portfolio_valuation_lines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('fx_rate_id');
            $table->dropColumn(['fx_rate', 'fx_effective_at', 'converted_market_value_amount']);
        });
    }
};
