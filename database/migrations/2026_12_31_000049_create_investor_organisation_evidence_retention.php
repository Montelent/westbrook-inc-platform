<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('investor_organisation_evidence_retention_policies', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organisation_account_id')->constrained('investor_organisation_accounts')->restrictOnDelete();
            $table->string('policy_code', 60);
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('retention_days');
            $table->date('effective_on');
            $table->string('status', 20)->default('in_review');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();
            $table->unique(['organisation_account_id', 'policy_code']);
        });
        Schema::create('investor_organisation_evidence_retention_records', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organisation_account_id')->constrained('investor_organisation_accounts')->restrictOnDelete();
            $table->foreignId('organisation_evidence_id')->unique()->constrained('investor_organisation_evidence')->restrictOnDelete();
            $table->foreignId('retention_policy_id')->constrained('investor_organisation_evidence_retention_policies')->restrictOnDelete();
            $table->date('retention_until');
            $table->boolean('legal_hold')->default(false);
            $table->string('lifecycle_status', 30)->default('retained');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['organisation_account_id', 'lifecycle_status', 'retention_until']);
        });
        Schema::create('investor_organisation_evidence_retention_events', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('retention_record_id')->constrained('investor_organisation_evidence_retention_records')->restrictOnDelete();
            $table->string('event_type', 40);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->text('note');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['retention_record_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investor_organisation_evidence_retention_events');
        Schema::dropIfExists('investor_organisation_evidence_retention_records');
        Schema::dropIfExists('investor_organisation_evidence_retention_policies');
    }
};
