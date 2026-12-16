<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_putaways', function (Blueprint $table): void {
            $table->foreignId('operational_task_id')->primary()->constrained()->restrictOnDelete();
            $table->foreignId('receipt_movement_id')->unique()->constrained('inventory_movements')->restrictOnDelete();
            $table->foreignId('logistic_unit_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('origin_location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('preferred_location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('held_location_id')->nullable()->unique()->constrained('locations')->restrictOnDelete();
            $table->foreignId('transfer_id')->nullable()->unique()->constrained('inventory_movements')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_putaways');
    }
};
