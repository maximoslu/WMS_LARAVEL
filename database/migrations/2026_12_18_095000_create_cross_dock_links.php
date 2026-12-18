<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cross_dock_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('merchandise_request_line_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('receipt_movement_id')->constrained('inventory_movements')->restrictOnDelete();
            $table->foreignId('stock_reservation_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('quantity_units');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cross_dock_links');
    }
};
