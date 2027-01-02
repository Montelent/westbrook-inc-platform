<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('investor_privacy_response_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('fulfilment_case_id')->unique()->constrained('investor_privacy_fulfilment_cases')->restrictOnDelete();
            $table->foreignId('disclosure_id')->constrained('investor_privacy_disclosures')->restrictOnDelete();
            $table->string('delivery_method',32);
            $table->string('recipient_reference',190);
            $table->string('dispatch_reference',190);
            $table->foreignId('dispatched_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('dispatched_at');
            $table->string('status',24)->default('awaiting_confirmation');
            $table->string('confirmation_reference',190)->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->text('confirmation_note')->nullable();
            $table->timestamps();
        });
        Schema::create('investor_privacy_response_delivery_events', function (Blueprint $table): void {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('delivery_id')->constrained('investor_privacy_response_deliveries')->restrictOnDelete();
            $table->string('event_type',40);
            $table->string('from_status',24)->nullable();
            $table->string('to_status',24)->nullable();
            $table->text('note');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->index(['delivery_id','created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investor_privacy_response_delivery_events');
        Schema::dropIfExists('investor_privacy_response_deliveries');
    }
};
