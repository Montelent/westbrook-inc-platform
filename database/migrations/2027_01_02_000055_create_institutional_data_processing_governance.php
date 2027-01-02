<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('investor_organisation_processing_activities', function (Blueprint $table): void {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('organisation_account_id')->constrained('investor_organisation_accounts')->restrictOnDelete();
            $table->string('activity_name', 160);
            $table->text('purpose_description');
            $table->string('lawful_basis_reference', 80)->nullable();
            $table->string('data_categories', 1200);
            $table->string('data_subject_categories', 600);
            $table->string('classification', 24)->default('confidential');
            $table->string('retention_reference', 160)->nullable();
            $table->string('recipient_categories', 800)->nullable();
            $table->string('international_transfer_reference', 500)->nullable();
            $table->string('status', 24)->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->index(['organisation_account_id','status']);
            $table->index(['classification','status']);
        });

        Schema::create('investor_organisation_consent_records', function (Blueprint $table): void {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('organisation_account_id')->constrained('investor_organisation_accounts')->restrictOnDelete();
            $table->foreignId('processing_activity_id')->nullable()->constrained('investor_organisation_processing_activities')->restrictOnDelete();
            $table->string('consent_subject_reference', 160);
            $table->string('purpose_reference', 160);
            $table->string('notice_version', 80);
            $table->string('consent_status', 24);
            $table->timestamp('captured_at');
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('capture_method', 48);
            $table->string('evidence_reference', 255)->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['organisation_account_id','consent_status']);
            $table->index(['consent_subject_reference','purpose_reference']);
        });

        Schema::create('investor_organisation_data_governance_events', function (Blueprint $table): void {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('organisation_account_id')->constrained('investor_organisation_accounts')->restrictOnDelete();
            $table->string('subject_type', 32);
            $table->unsignedBigInteger('subject_id');
            $table->string('event_type', 48);
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32)->nullable();
            $table->text('note');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->index(['organisation_account_id','subject_type','subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investor_organisation_data_governance_events');
        Schema::dropIfExists('investor_organisation_consent_records');
        Schema::dropIfExists('investor_organisation_processing_activities');
    }
};
