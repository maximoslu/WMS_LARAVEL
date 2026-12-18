<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_periods', fn (Blueprint $table) => $table->timestamp('shared_at')->nullable());
        Schema::create('billing_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('original_operation_id')->constrained('billing_operations')->restrictOnDelete();
            $table->foreignId('target_period_id')->constrained('billing_periods')->restrictOnDelete();
            $table->uuid('operation_key');
            $table->unsignedBigInteger('previous_cents');
            $table->unsignedBigInteger('corrected_cents');
            $table->unsignedInteger('corrected_milli');
            $table->string('reason', 1000);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['client_id', 'operation_key'], 'billing_adjustment_key');
        });
        Schema::create('billing_service_works', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('billing_service_id')->constrained()->restrictOnDelete();
            $table->uuid('operation_key')->unique();
            $table->string('reference', 160);
            $table->string('instruction', 500);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        Schema::create('billing_external_documents', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('billing_period_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('issuer', 90);
            $table->string('external_key', 100);
            $table->string('series', 32);
            $table->string('number', 48);
            $table->date('issued_on');
            $table->date('due_on')->nullable();
            $table->bigInteger('net_cents');
            $table->bigInteger('tax_cents');
            $table->bigInteger('total_cents');
            $table->unsignedBigInteger('paid_cents')->default(0);
            $table->foreignId('rectifies_id')->nullable()->constrained('billing_external_documents', indexName: 'billing_document_rectifies')->restrictOnDelete();
            $table->longText('pdf');
            $table->char('pdf_hash', 64);
            $table->timestamp('shared_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['issuer', 'external_key'], 'billing_external_issuer_key');
            $table->unique(['issuer', 'series', 'number'], 'billing_external_series_number');
        });
    }

    public function down(): void
    {
        if (DB::table('billing_external_documents')->exists() || DB::table('billing_service_works')->exists() || DB::table('billing_adjustments')->exists()
            || DB::table('billing_periods')->whereNotNull('shared_at')->exists()) {
            throw new LogicException('Conserva las referencias externas, tareas, publicaciones y ajustes antes de revertir.');
        }
        Schema::dropIfExists('billing_external_documents');
        Schema::dropIfExists('billing_service_works');
        Schema::dropIfExists('billing_adjustments');
        Schema::table('billing_periods', fn (Blueprint $table) => $table->dropColumn('shared_at'));
    }
};
