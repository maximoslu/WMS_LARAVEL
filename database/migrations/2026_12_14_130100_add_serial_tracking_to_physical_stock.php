<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_receipt_lines', function (Blueprint $table): void {
            $table->json('serial_numbers')->nullable();
        });
        Schema::table('goods_dispatch_line_allocations', function (Blueprint $table): void {
            $table->json('serial_numbers')->nullable();
        });
        Schema::table('stock_pallets', function (Blueprint $table): void {
            $table->boolean('serial_tracked')->default(false);
        });
        Schema::create('stock_serials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('stock_pallet_id')->constrained()->restrictOnDelete();
            $table->foreignId('goods_receipt_line_id')->constrained()->restrictOnDelete();
            $table->string('number', 100);
            $table->char('number_key', 64);
            $table->unique(['item_id', 'number_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_serials');
        Schema::table('stock_pallets', fn (Blueprint $table) => $table->dropColumn('serial_tracked'));
        Schema::table('goods_dispatch_line_allocations', fn (Blueprint $table) => $table->dropColumn('serial_numbers'));
        Schema::table('goods_receipt_lines', fn (Blueprint $table) => $table->dropColumn('serial_numbers'));
    }
};
