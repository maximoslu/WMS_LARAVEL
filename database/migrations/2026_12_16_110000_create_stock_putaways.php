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
            $table->foreignId('receipt_movement_id')->constrained('inventory_movements')->restrictOnDelete();
            $table->foreignId('logistic_unit_id')->constrained()->restrictOnDelete();
            $table->boolean('putaway_slot')->nullable()->default(true);
            $table->unique(['receipt_movement_id', 'putaway_slot']);
            $table->unique(['logistic_unit_id', 'putaway_slot']);
            $table->foreignId('origin_location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('replenishment_destination_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('replenishment_transfer_id')->nullable()->unique()->constrained('inventory_movements')->restrictOnDelete();
            $table->foreignId('pending_replenishment_unit_id')->nullable()->constrained('logistic_units', indexName: 'putaway_pending_replenishment_unit_fk')->restrictOnDelete();
            $table->unique('pending_replenishment_unit_id', 'putaway_pending_replenishment_unit_unique');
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
