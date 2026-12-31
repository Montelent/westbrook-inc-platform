<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('investor_organisation_evidence_documents', function (Blueprint $table): void {
            $table->string('scan_method', 100)->nullable()->after('scan_status');
            $table->string('scan_reference', 255)->nullable()->after('scan_method');
        });
    }

    public function down(): void
    {
        Schema::table('investor_organisation_evidence_documents', function (Blueprint $table): void {
            $table->dropColumn(['scan_method','scan_reference']);
        });
    }
};
