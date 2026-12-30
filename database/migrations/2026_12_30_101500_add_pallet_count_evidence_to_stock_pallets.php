<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_pallets', function (Blueprint $table): void {
            $table->boolean('pallet_count_evidenced')->default(false);
        });
        Schema::table('goods_receipt_lines', function (Blueprint $table): void {
            $table->unsignedInteger('physical_pallet_count')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stock_pallets', fn (Blueprint $table) => $table->dropColumn('pallet_count_evidenced'));
        Schema::table('goods_receipt_lines', fn (Blueprint $table) => $table->dropColumn('physical_pallet_count'));
    }
};
