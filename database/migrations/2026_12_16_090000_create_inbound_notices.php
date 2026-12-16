<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbound_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('expected_on')->nullable();
            $table->text('notes')->nullable();
            $table->string('external_source', 80)->nullable();
            $table->string('external_id', 160)->nullable();
            $table->char('external_key', 64)->nullable();
            $table->char('external_fingerprint', 64)->nullable();
            $table->timestamps();

            $table->unique(['client_id', 'external_key']);
            $table->index(['client_id', 'warehouse_id']);
        });

        Schema::create('inbound_notice_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inbound_notice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('expected_units');
            $table->unique(['inbound_notice_id', 'item_id']);
        });

        Schema::table('goods_receipts', function (Blueprint $table): void {
            $table->foreignId('inbound_notice_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('inbound_notices')->exists()) {
            throw new RuntimeException('Hay avisos registrados. Conserva su historial y revierte el código mediante el despliegue.');
        }

        Schema::table('goods_receipts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('inbound_notice_id');
        });
        Schema::dropIfExists('inbound_notice_lines');
        Schema::dropIfExists('inbound_notices');
    }
};
