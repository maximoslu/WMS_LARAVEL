<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('return_cases', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->char('creation_hash', 64);
            $table->foreignId('client_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('goods_dispatch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 16);
            $table->string('state', 16);
            $table->string('external_reference', 120)->nullable();
            $table->text('reason');
            $table->boolean('requires_client_decision')->default(false);
            $table->timestamp('authorized_at')->nullable();
            $table->timestamp('arrived_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['client_id', 'state']);
        });

        Schema::create('return_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('return_case_id')->constrained()->restrictOnDelete();
            $table->foreignId('inventory_movement_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('goods_receipt_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->uuid('operation_key');
            $table->char('creation_hash', 64);
            $table->string('description');
            $table->unsignedInteger('expected_units')->default(0);
            $table->unsignedInteger('received_units')->nullable();
            $table->string('state', 16)->default('expected');
            $table->string('classification', 24)->nullable();
            $table->string('defect', 1000)->nullable();
            $table->json('observations')->nullable();
            $table->string('evidence_path')->nullable();
            $table->string('evidence_mime', 80)->nullable();
            $table->char('evidence_hash', 64)->nullable();
            $table->foreignId('inspected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision_reason', 1000)->nullable();
            $table->timestamps();
            $table->unique(['return_case_id', 'operation_key']);
            $table->index(['inventory_movement_id', 'goods_receipt_id'], 'returns_movement_posted_idx');
        });

        Schema::create('return_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('return_case_id')->constrained()->restrictOnDelete();
            $table->foreignId('return_line_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('operation_key');
            $table->char('fingerprint', 64);
            $table->string('action', 30);
            $table->string('visibility', 12)->default('internal');
            $table->text('message')->nullable();
            $table->json('details')->nullable();
            $table->timestamps();
            $table->unique(['return_case_id', 'operation_key']);
        });

        Schema::create('inventory_shortage_cursors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_inventory_session_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('reference', 120)->unique();
            $table->string('result', 40);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('return_cases')->exists() || DB::table('inventory_shortage_cursors')->exists()) {
            throw new RuntimeException('U07 tiene historial operativo. Conserva los expedientes y revierte solo el código.');
        }
        Schema::dropIfExists('inventory_shortage_cursors');
        Schema::dropIfExists('return_events');
        Schema::dropIfExists('return_lines');
        Schema::dropIfExists('return_cases');
    }
};
