<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('benchmark_indices', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('benchmark_code', 64)->unique();
            $table->string('name', 180);
            $table->string('benchmark_type', 24);
            $table->char('currency_code', 3);
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->string('provider_name', 160)->nullable();
            $table->string('methodology_reference', 255)->nullable();
            $table->string('status', 16)->default('active');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['status', 'benchmark_type']);
        });

        Schema::create('benchmark_observations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('benchmark_id')->constrained('benchmark_indices')->restrictOnDelete();
            $table->date('as_of_date');
            $table->decimal('index_level', 28, 12);
            $table->string('source_type', 16);
            $table->string('source_reference', 180);
            $table->char('payload_hash', 64);
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('received_at');
            $table->timestampsTz();
            $table->unique(['benchmark_id', 'as_of_date', 'source_reference'], 'westbrook_benchmark_observation_source_unique');
            $table->index(['benchmark_id', 'as_of_date']);
        });

        Schema::create('benchmark_observation_reviews', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('benchmark_observation_id')->constrained('benchmark_observations')->restrictOnDelete();
            $table->string('decision', 16);
            $table->string('note', 1000);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
            $table->unique('benchmark_observation_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE benchmark_indices
    ADD CONSTRAINT westbrook_benchmark_type CHECK (benchmark_type IN ('equity_index','fixed_income_index','commodity_index','currency_index','custom')),
    ADD CONSTRAINT westbrook_benchmark_status CHECK (status IN ('active','inactive')),
    ADD CONSTRAINT westbrook_benchmark_name CHECK (length(trim(name)) >= 2);

ALTER TABLE benchmark_observations
    ADD CONSTRAINT westbrook_benchmark_level CHECK (index_level > 0),
    ADD CONSTRAINT westbrook_benchmark_source CHECK (source_type IN ('published_reference','provider','manual')),
    ADD CONSTRAINT westbrook_benchmark_hash CHECK (payload_hash ~ '^[a-f0-9]{64}$');

ALTER TABLE benchmark_observation_reviews
    ADD CONSTRAINT westbrook_benchmark_review_decision CHECK (decision IN ('accepted','quarantined')),
    ADD CONSTRAINT westbrook_benchmark_review_note CHECK (length(trim(note)) >= 8);

CREATE OR REPLACE FUNCTION westbrook_guard_benchmark_observation() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Benchmark observations are immutable; record a corrected source observation instead';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_benchmark_observation_guard
BEFORE UPDATE OR DELETE ON benchmark_observations
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_benchmark_observation();

CREATE OR REPLACE FUNCTION westbrook_guard_benchmark_observation_review() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Benchmark observation reviews are immutable and retained for audit';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_benchmark_observation_review_guard
BEFORE UPDATE OR DELETE ON benchmark_observation_reviews
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_benchmark_observation_review();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_benchmark_observation_review_guard ON benchmark_observation_reviews; DROP FUNCTION IF EXISTS westbrook_guard_benchmark_observation_review(); DROP TRIGGER IF EXISTS westbrook_benchmark_observation_guard ON benchmark_observations; DROP FUNCTION IF EXISTS westbrook_guard_benchmark_observation();');
        }

        Schema::dropIfExists('benchmark_observation_reviews');
        Schema::dropIfExists('benchmark_observations');
        Schema::dropIfExists('benchmark_indices');
    }
};
