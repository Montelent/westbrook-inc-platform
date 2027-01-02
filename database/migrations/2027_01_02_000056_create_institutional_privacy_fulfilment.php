<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('investor_privacy_fulfilment_cases', function (Blueprint $table): void {
            $table->id(); $table->uuid()->unique();
            $table->foreignId('privacy_request_id')->unique()->constrained('investor_organisation_privacy_requests')->restrictOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('identity_status',24)->default('pending');
            $table->string('identity_evidence_reference',190)->nullable();
            $table->foreignId('identity_reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('identity_reviewed_at')->nullable();
            $table->date('response_due_at')->nullable();
            $table->string('fulfilment_status',32)->default('identity_pending');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('investor_privacy_fulfilment_tasks', function (Blueprint $table): void {
            $table->id(); $table->uuid()->unique();
            $table->foreignId('fulfilment_case_id')->constrained('investor_privacy_fulfilment_cases')->restrictOnDelete();
            $table->string('task_type',48); $table->string('data_source_reference',190)->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->restrictOnDelete();
            $table->date('due_at')->nullable(); $table->string('status',24)->default('open');
            $table->text('completion_note')->nullable(); $table->foreignId('completed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('completed_at')->nullable(); $table->timestamps();
            $table->index(['fulfilment_case_id','status']);
        });
        Schema::create('investor_privacy_disclosures', function (Blueprint $table): void {
            $table->id(); $table->uuid()->unique();
            $table->foreignId('fulfilment_case_id')->constrained('investor_privacy_fulfilment_cases')->restrictOnDelete();
            $table->string('artifact_reference',190); $table->string('redaction_status',24);
            $table->string('redaction_evidence_reference',190)->nullable();
            $table->string('disclosure_method',32); $table->text('note');
            $table->string('status',24)->default('pending_approval');
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable(); $table->timestamps();
        });
        Schema::create('investor_privacy_fulfilment_events', function (Blueprint $table): void {
            $table->id(); $table->uuid()->unique();
            $table->foreignId('fulfilment_case_id')->constrained('investor_privacy_fulfilment_cases')->restrictOnDelete();
            $table->string('event_type',48); $table->string('from_status',32)->nullable();
            $table->string('to_status',32)->nullable(); $table->text('note');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete(); $table->timestamp('created_at');
            $table->index(['fulfilment_case_id','created_at']);
        });
        Schema::create('investor_privacy_request_appeals', function (Blueprint $table): void {
            $table->id(); $table->uuid()->unique();
            $table->foreignId('privacy_request_id')->constrained('investor_organisation_privacy_requests')->restrictOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->text('reason'); $table->string('status',24)->default('submitted');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('review_note')->nullable(); $table->timestamp('reviewed_at')->nullable(); $table->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('investor_privacy_request_appeals');
        Schema::dropIfExists('investor_privacy_fulfilment_events');
        Schema::dropIfExists('investor_privacy_disclosures');
        Schema::dropIfExists('investor_privacy_fulfilment_tasks');
        Schema::dropIfExists('investor_privacy_fulfilment_cases');
    }
};
