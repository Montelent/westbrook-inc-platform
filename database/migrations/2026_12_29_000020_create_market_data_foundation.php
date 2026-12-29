<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_instruments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('symbol', 40);
            $table->string('name', 180);
            $table->string('asset_class', 24);
            $table->string('venue', 80)->nullable();
            $table->char('quote_currency_code', 3);
            $table->foreign('quote_currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->string('provider_symbol', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['symbol', 'venue'], 'westbrook_market_instrument_identity_uq');
            $table->index(['asset_class', 'is_active']);
        });

        Schema::create('market_data_observations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('instrument_id')->constrained('market_instruments')->restrictOnDelete();
            $table->string('provider_code', 60);
            $table->string('provider_reference', 180);
            $table->char('quote_currency_code', 3);
            $table->foreign('quote_currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->decimal('last_price', 30, 12)->nullable();
            $table->decimal('bid_price', 30, 12)->nullable();
            $table->decimal('ask_price', 30, 12)->nullable();
            $table->decimal('volume', 30, 8)->nullable();
            $table->timestampTz('observed_at');
            $table->timestampTz('received_at');
            $table->string('quality_status', 16)->default('unreviewed');
            $table->char('payload_hash', 64);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['provider_code', 'provider_reference'], 'westbrook_market_provider_ref_uq');
            $table->index(['instrument_id', 'observed_at']);
            $table->index(['quality_status', 'received_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE market_instruments
    ADD CONSTRAINT westbrook_market_asset_class CHECK (asset_class IN ('equity','fund','bond','index','fx_pair','commodity','crypto','other'));
ALTER TABLE market_data_observations
    ADD CONSTRAINT westbrook_market_positive_prices CHECK (
        (last_price IS NULL OR last_price > 0) AND
        (bid_price IS NULL OR bid_price > 0) AND
        (ask_price IS NULL OR ask_price > 0) AND
        (volume IS NULL OR volume >= 0)
    ),
    ADD CONSTRAINT westbrook_market_bid_ask CHECK (bid_price IS NULL OR ask_price IS NULL OR bid_price <= ask_price),
    ADD CONSTRAINT westbrook_market_has_price CHECK (last_price IS NOT NULL OR (bid_price IS NOT NULL AND ask_price IS NOT NULL)),
    ADD CONSTRAINT westbrook_market_quality CHECK (quality_status IN ('unreviewed','accepted','quarantined'));
CREATE OR REPLACE FUNCTION westbrook_guard_market_observation() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Market observations are immutable and retained for audit';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_market_observation_guard
BEFORE UPDATE OR DELETE ON market_data_observations
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_market_observation();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_market_observation_guard ON market_data_observations; DROP FUNCTION IF EXISTS westbrook_guard_market_observation();');
        }

        Schema::dropIfExists('market_data_observations');
        Schema::dropIfExists('market_instruments');
    }
};
