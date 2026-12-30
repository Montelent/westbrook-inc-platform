<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trading_operations_exceptions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('category', 48);
            $table->string('severity', 12);
            $table->string('status', 16)->default('open');
            $table->string('source_type', 64);
            $table->uuid('source_uuid');
            $table->foreignId('trade_order_instruction_id')->nullable()->constrained('trade_order_instructions')->restrictOnDelete();
            $table->foreignId('portfolio_id')->nullable()->constrained('investment_portfolios')->restrictOnDelete();
            $table->string('title', 180);
            $table->string('description', 1000);
            $table->jsonb('details');
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->string('resolution_note', 1000)->nullable();
            $table->timestampsTz();
            $table->unique(['category', 'source_type', 'source_uuid'], 'westbrook_trading_exception_source_unique');
            $table->index(['status', 'severity', 'created_at']);
        });

        Schema::create('trading_operations_exception_events', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('exception_id')->constrained('trading_operations_exceptions')->restrictOnDelete();
            $table->string('event_type', 24);
            $table->string('note', 1000)->nullable();
            $table->jsonb('metadata');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('occurred_at');
            $table->timestampsTz();
            $table->index(['exception_id', 'occurred_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
ALTER TABLE trading_operations_exceptions
    ADD CONSTRAINT westbrook_trading_exception_severity CHECK (severity IN ('low','medium','high','critical')),
    ADD CONSTRAINT westbrook_trading_exception_status CHECK (status IN ('open','in_review','resolved')),
    ADD CONSTRAINT westbrook_trading_exception_details CHECK (jsonb_typeof(details) = 'object'),
    ADD CONSTRAINT westbrook_trading_exception_resolution CHECK (
        (status = 'resolved' AND resolved_by IS NOT NULL AND resolved_at IS NOT NULL AND length(trim(COALESCE(resolution_note,''))) >= 8)
        OR (status <> 'resolved' AND resolved_by IS NULL AND resolved_at IS NULL AND resolution_note IS NULL)
    );

ALTER TABLE trading_operations_exception_events
    ADD CONSTRAINT westbrook_trading_exception_event_type CHECK (event_type IN ('opened','assigned','note_added','resolved','reopened')),
    ADD CONSTRAINT westbrook_trading_exception_event_metadata CHECK (jsonb_typeof(metadata) = 'object');

CREATE OR REPLACE FUNCTION westbrook_guard_trading_operations_exception() RETURNS trigger AS $fn$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Trading operations exceptions cannot be deleted';
    END IF;
    IF (to_jsonb(NEW) - ARRAY['status','assigned_to','resolved_by','resolved_at','resolution_note','updated_at'])
       <> (to_jsonb(OLD) - ARRAY['status','assigned_to','resolved_by','resolved_at','resolution_note','updated_at']) THEN
        RAISE EXCEPTION 'Trading operations exception source evidence is immutable';
    END IF;
    RETURN NEW;
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trading_operations_exception_guard
BEFORE UPDATE OR DELETE ON trading_operations_exceptions
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trading_operations_exception();

CREATE OR REPLACE FUNCTION westbrook_guard_trading_operations_exception_event() RETURNS trigger AS $fn$
BEGIN
    RAISE EXCEPTION 'Trading operations exception events are immutable';
END;
$fn$ LANGUAGE plpgsql;

CREATE TRIGGER westbrook_trading_operations_exception_event_guard
BEFORE UPDATE OR DELETE ON trading_operations_exception_events
FOR EACH ROW EXECUTE FUNCTION westbrook_guard_trading_operations_exception_event();
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS westbrook_trading_operations_exception_event_guard ON trading_operations_exception_events; DROP FUNCTION IF EXISTS westbrook_guard_trading_operations_exception_event(); DROP TRIGGER IF EXISTS westbrook_trading_operations_exception_guard ON trading_operations_exceptions; DROP FUNCTION IF EXISTS westbrook_guard_trading_operations_exception();');
        }

        Schema::dropIfExists('trading_operations_exception_events');
        Schema::dropIfExists('trading_operations_exceptions');
    }
};
