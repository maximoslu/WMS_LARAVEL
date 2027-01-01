<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['stock_pallets', 'goods_receipt_lines'] as $name) {
            if (! Schema::hasColumn($name, 'additional_peaks')) {
                Schema::table($name, function (Blueprint $table): void {
                    $table->json('additional_peaks')->nullable();
                });
            }
        }

        foreach (['goods_dispatch_lines', 'merchandise_request_lines'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->unsignedInteger('stock_peak_index')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // Keep the expanded schema when rolling back application code.
        throw new LogicException('La reversión del código conserva este esquema y el historial de picos.');
    }
};
