<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('investor_organisation_evidence_documents', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organisation_account_id')->constrained('investor_organisation_accounts')->restrictOnDelete();
            $table->foreignId('organisation_evidence_id')->constrained('investor_organisation_evidence')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('storage_disk', 60);
            $table->string('storage_path', 500);
            $table->string('original_filename', 255);
            $table->string('detected_mime', 120);
            $table->string('extension', 12);
            $table->unsignedBigInteger('size_bytes');
            $table->char('content_sha256', 64);
            $table->string('scan_status', 20)->default('pending');
            $table->string('document_status', 20)->default('quarantined');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();
            $table->unique(['organisation_evidence_id', 'version']);
            $table->index(['organisation_account_id', 'document_status', 'scan_status']);
        });

        Schema::create('investor_organisation_evidence_document_access_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('document_id')->constrained('investor_organisation_evidence_documents')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 30);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent_hash', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['document_id', 'created_at']);
            $table->index(['actor_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investor_organisation_evidence_document_access_logs');
        Schema::dropIfExists('investor_organisation_evidence_documents');
    }
};
