<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('investor_organisation_privacy_requests', function (Blueprint $table): void {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('organisation_account_id')->constrained('investor_organisation_accounts')->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('request_type', 32);
            $table->text('description');
            $table->string('status', 24)->default('submitted');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->index(['organisation_account_id','status']);
            $table->index(['request_type','created_at']);
        });
        Schema::create('investor_organisation_privacy_request_events', function (Blueprint $table): void {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('privacy_request_id')->constrained('investor_organisation_privacy_requests')->restrictOnDelete();
            $table->string('event_type', 48);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24)->nullable();
            $table->text('note');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->index(['privacy_request_id','created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investor_organisation_privacy_request_events');
        Schema::dropIfExists('investor_organisation_privacy_requests');
    }
};
