<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_dispatch_line_allocations', function (Blueprint $table): void {
            $table->json('logistic_unit_codes')->nullable();
        });

        Schema::create('logistic_units', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 24)->unique();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('stock_pallet_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20);
            $table->string('kind', 12);
            $table->json('contents');
            $table->uuid('operation_key');
            $table->unsignedSmallInteger('operation_index')->default(0);
            $table->char('operation_fingerprint', 64);
            $table->timestamps();
            $table->index(['stock_pallet_id', 'status']);
            $table->unique(['client_id', 'operation_key', 'operation_index'], 'logistic_units_operation_unique');
        });

        Schema::create('logistic_unit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('logistic_unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 20);
            $table->json('detail');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('logistic_unit_events');
        Schema::dropIfExists('logistic_units');
        Schema::table('goods_dispatch_line_allocations', function (Blueprint $table): void {
            $table->dropColumn('logistic_unit_codes');
        });
    }
};
