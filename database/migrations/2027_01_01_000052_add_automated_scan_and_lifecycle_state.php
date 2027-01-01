<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('investor_organisation_evidence_documents', function (Blueprint $table): void {
            $table->string('malware_scan_status', 20)->default('pending')->after('scan_reference');
            $table->string('scanner_provider', 100)->nullable()->after('malware_scan_status');
            $table->string('scanner_reference', 255)->nullable()->after('scanner_provider');
            $table->timestamp('malware_scanned_at')->nullable()->after('scanner_reference');
            $table->string('malware_scan_message', 500)->nullable()->after('malware_scanned_at');
            $table->index(['malware_scan_status', 'document_status'], 'evidence_doc_scan_lifecycle_idx');
        });
    }

    public function down(): void
    {
        Schema::table('investor_organisation_evidence_documents', function (Blueprint $table): void {
            $table->dropIndex('evidence_doc_scan_lifecycle_idx');
            $table->dropColumn(['malware_scan_status','scanner_provider','scanner_reference','malware_scanned_at','malware_scan_message']);
        });
    }
};
