<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('investor_organisation_ownership_changes', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organisation_account_id')->constrained('investor_organisation_accounts')->restrictOnDelete();
            $table->string('change_type', 40);
            $table->text('change_summary');
            $table->text('reason');
            $table->foreignId('current_control_party_id')->nullable()->constrained('investor_organisation_control_parties')->restrictOnDelete();
            $table->foreignId('proposed_control_party_id')->nullable()->constrained('investor_organisation_control_parties')->restrictOnDelete();
            $table->foreignId('supporting_evidence_id')->nullable()->constrained('investor_organisation_evidence')->restrictOnDelete();
            $table->date('proposed_effective_date')->nullable();
            $table->string('status', 24)->default('in_review');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestampsTz();
            $table->index(['organisation_account_id','status']);
        });
        Schema::create('investor_organisation_ownership_change_reviews', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('ownership_change_id')->constrained('investor_organisation_ownership_changes')->restrictOnDelete();
            $table->string('decision', 24);
            $table->string('note', 500);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
            $table->unique('ownership_change_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investor_organisation_ownership_change_reviews');
        Schema::dropIfExists('investor_organisation_ownership_changes');
    }
};
