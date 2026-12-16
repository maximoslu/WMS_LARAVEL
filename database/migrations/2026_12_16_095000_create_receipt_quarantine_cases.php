<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipt_quarantine_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained()->restrictOnDelete();
            $table->foreignId('goods_receipt_line_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('stock_pallet_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->unsignedInteger('quantity_units');
            $table->string('status', 16);
            $table->string('reason', 1000);
            $table->string('evidence_path');
            $table->string('evidence_mime', 80);
            $table->char('evidence_hash', 64);
            $table->uuid('operation_key');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('held_at')->nullable();
            $table->uuid('release_operation_key')->nullable();
            $table->string('release_reason', 1000)->nullable();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('receipt_quarantine_cases')->exists()) {
            throw new RuntimeException('La cuarentena tiene historial. Conserva la tabla y revierte solo el código mediante un plan de recuperación.');
        }

        Schema::dropIfExists('receipt_quarantine_cases');
    }
};
