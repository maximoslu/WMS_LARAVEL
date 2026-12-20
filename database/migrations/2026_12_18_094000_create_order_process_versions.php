<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_process_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('template', 24);
            $table->unsignedInteger('version');
            $table->json('steps');
            $table->timestamp('created_at');
            $table->unique(['client_id', 'warehouse_id', 'template', 'version'], 'order_process_version_scope');
        });

        Schema::create('order_process_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('merchandise_request_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('order_process_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
        });

        Schema::create('order_process_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_process_assignment_id')->constrained()->restrictOnDelete();
            $table->foreignId('goods_dispatch_id')->constrained()->restrictOnDelete();
            $table->foreignId('checked_by')->constrained('users')->restrictOnDelete();
            $table->string('step', 24);
            $table->string('load_fingerprint', 64);
            $table->string('evidence', 500);
            $table->unsignedInteger('weight_g')->nullable();
            $table->timestamp('created_at');
            $table->unique(['goods_dispatch_id', 'load_fingerprint', 'step'], 'order_process_load_check');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_process_checks');
        Schema::dropIfExists('order_process_assignments');
        Schema::dropIfExists('order_process_versions');
    }
};
