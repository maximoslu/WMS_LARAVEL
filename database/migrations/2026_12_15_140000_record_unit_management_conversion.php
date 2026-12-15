<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_pallets', fn (Blueprint $table) => $table->timestamp('unit_management_converted_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('stock_pallets', fn (Blueprint $table) => $table->dropColumn('unit_management_converted_at'));
    }
};
