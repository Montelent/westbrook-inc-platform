<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('investor_organisation_evidence_documents', function (Blueprint $table): void {
            $table->timestamp('storage_deleted_at')->nullable()->after('malware_scan_message');
        });
        Schema::table('investor_organisation_evidence_retention_records', function (Blueprint $table): void {
            $table->timestamp('disposed_at')->nullable()->after('requested_by');
        });
    }

    public function down(): void
    {
        Schema::table('investor_organisation_evidence_retention_records', fn (Blueprint $table) => $table->dropColumn('disposed_at'));
        Schema::table('investor_organisation_evidence_documents', fn (Blueprint $table) => $table->dropColumn('storage_deleted_at'));
    }
};
