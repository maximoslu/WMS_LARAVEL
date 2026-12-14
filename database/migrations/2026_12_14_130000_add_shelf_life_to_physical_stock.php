<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_receipt_lines', function (Blueprint $table): void {
            $table->json('shelf_life')->nullable();
        });

        Schema::table('stock_pallets', function (Blueprint $table): void {
            $table->json('shelf_life')->nullable();
            $table->char('shelf_life_key', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stock_pallets', function (Blueprint $table): void {
            $table->dropColumn(['shelf_life', 'shelf_life_key']);
        });

        Schema::table('goods_receipt_lines', function (Blueprint $table): void {
            $table->dropColumn('shelf_life');
        });
    }
};
