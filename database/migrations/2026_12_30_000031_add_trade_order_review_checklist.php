<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trade_order_instructions', function ($table): void {
            $table->jsonb('review_checklist')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE trade_order_instructions
    ADD CONSTRAINT westbrook_trade_order_review_checklist CHECK (
        (
            status <> 'approved'
            AND (review_checklist IS NULL OR jsonb_typeof(review_checklist) = 'object')
        )
        OR (
            status = 'approved'
            AND review_checklist IS NOT NULL
            AND jsonb_typeof(review_checklist) = 'object'
            AND review_checklist->>'mandate_scope' = 'true'
            AND review_checklist->>'cash_or_holdings' = 'true'
            AND review_checklist->>'risk_limits' = 'true'
            AND review_checklist->>'market_conditions' = 'true'
            AND review_checklist->>'compliance_screening' = 'true'
            AND review_checklist->>'settlement_readiness' = 'true'
        )
    );
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('ALTER TABLE trade_order_instructions DROP CONSTRAINT IF EXISTS westbrook_trade_order_review_checklist;');
        }

        Schema::table('trade_order_instructions', function ($table): void {
            $table->dropColumn('review_checklist');
        });
    }
};
