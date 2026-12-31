<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('investor_organisation_obligations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organisation_account_id')->constrained('investor_organisation_accounts')->restrictOnDelete();
            $table->string('obligation_type', 60);
            $table->string('title', 180);
            $table->text('description');
            $table->string('jurisdiction', 120);
            $table->string('authority_reference', 180)->nullable();
            $table->date('due_date')->nullable();
            $table->string('frequency', 30)->default('one_off');
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('supporting_evidence_id')->nullable()->constrained('investor_organisation_evidence')->restrictOnDelete();
            $table->string('status', 24)->default('in_review');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestampsTz();
            $table->index(['organisation_account_id','status','due_date']);
        });
        Schema::create('investor_organisation_obligation_reviews', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('obligation_id')->constrained('investor_organisation_obligations')->restrictOnDelete();
            $table->string('decision', 24);
            $table->string('note', 500);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
            $table->unique('obligation_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investor_organisation_obligation_reviews');
        Schema::dropIfExists('investor_organisation_obligations');
    }
};
