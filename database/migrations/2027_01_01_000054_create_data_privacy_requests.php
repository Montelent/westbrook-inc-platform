<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('data_privacy_requests', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('subject_user_id')->constrained('users')->restrictOnDelete();
            $table->string('request_type', 30);
            $table->text('description');
            $table->string('status', 24)->default('submitted');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_decision', 30)->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->index(['subject_user_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
        Schema::create('data_privacy_request_events', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('privacy_request_id')->constrained('data_privacy_requests')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('event_type', 40);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24)->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['privacy_request_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_privacy_request_events');
        Schema::dropIfExists('data_privacy_requests');
    }
};
