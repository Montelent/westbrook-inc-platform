<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investor_organisation_evidence', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organisation_account_id')->constrained('investor_organisation_accounts')->restrictOnDelete();
            $table->string('evidence_type', 40);
            $table->string('description', 180);
            $table->string('storage_reference', 500)->nullable();
            $table->char('content_sha256', 64)->nullable();
            $table->string('source_reference', 255)->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('status', 16)->default('in_review');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestampsTz();
            $table->index(['organisation_account_id', 'status']);
            $table->index(['evidence_type', 'expires_on']);
        });

        Schema::create('investor_organisation_evidence_reviews', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organisation_evidence_id')->constrained('investor_organisation_evidence')->restrictOnDelete();
            $table->string('decision', 16);
            $table->string('note', 500);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
            $table->unique('organisation_evidence_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investor_organisation_evidence_reviews');
        Schema::dropIfExists('investor_organisation_evidence');
    }
};
