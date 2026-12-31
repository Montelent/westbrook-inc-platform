<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investor_organisation_control_parties', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organisation_account_id')->constrained('investor_organisation_accounts')->restrictOnDelete();
            $table->string('party_type', 24);
            $table->text('legal_name');
            $table->text('identifier_reference')->nullable();
            $table->char('country_code', 2)->nullable();
            $table->decimal('ownership_percentage', 7, 4)->nullable();
            $table->string('control_basis', 120)->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->string('status', 16)->default('in_review');
            $table->foreignId('supporting_evidence_id')->nullable()->constrained('investor_organisation_evidence')->restrictOnDelete();
            $table->foreignId('declared_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestampsTz();
            $table->index(['organisation_account_id', 'party_type', 'status']);
        });

        Schema::create('investor_organisation_control_party_reviews', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('control_party_id')->constrained('investor_organisation_control_parties')->restrictOnDelete();
            $table->string('decision', 16);
            $table->string('note', 500);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
            $table->unique('control_party_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investor_organisation_control_party_reviews');
        Schema::dropIfExists('investor_organisation_control_parties');
    }
};
