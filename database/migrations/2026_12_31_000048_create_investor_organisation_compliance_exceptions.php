<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('investor_organisation_compliance_exceptions', function(Blueprint $t): void {
   $t->id(); $t->uuid()->unique(); $t->foreignId('obligation_id')->constrained('investor_organisation_obligations'); $t->foreignId('organisation_account_id')->constrained('investor_organisation_accounts');
   $t->string('exception_type',40); $t->string('severity',20)->default('high'); $t->string('status',24)->default('open'); $t->text('summary');
   $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete(); $t->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete(); $t->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamp('resolved_at')->nullable(); $t->text('resolution_note')->nullable(); $t->timestamps();
   $t->index(['organisation_account_id','status','severity']); $t->index(['obligation_id','exception_type','status']);
  });
  Schema::create('investor_organisation_compliance_exception_reviews',function(Blueprint $t):void {
   $t->id(); $t->uuid()->unique(); $t->foreignId('exception_id')->constrained('investor_organisation_compliance_exceptions'); $t->string('decision',24); $t->text('note'); $t->foreignId('reviewed_by')->constrained('users'); $t->timestamp('reviewed_at'); $t->timestamps();
  });
 }
 public function down(): void { Schema::dropIfExists('investor_organisation_compliance_exception_reviews'); Schema::dropIfExists('investor_organisation_compliance_exceptions'); }
};