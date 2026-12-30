<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_receipts', function (Blueprint $table): void {
            $table->date('document_date')->nullable();
        });
        Schema::table('goods_receipt_lines', function (Blueprint $table): void {
            $table->foreignId('unlocated_warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->unsignedInteger('observed_pallet_count')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('goods_receipt_lines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('unlocated_warehouse_id');
            $table->dropColumn('observed_pallet_count');
        });
        Schema::table('goods_receipts', function (Blueprint $table): void {
            $table->dropColumn('document_date');
        });
    }
};
