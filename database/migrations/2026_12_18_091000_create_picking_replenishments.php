<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('picking_replenishment_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('reserve_location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('picking_location_id')->constrained('locations')->restrictOnDelete();
            $table->unsignedInteger('minimum_units');
            $table->unsignedInteger('maximum_units');
            $table->timestamps();
            $table->unique(['warehouse_id', 'item_id'], 'picking_replenishment_item_scope');
        });

        Schema::create('picking_replenishments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rule_id')->constrained('picking_replenishment_rules')->restrictOnDelete();
            $table->foreignId('stock_pallet_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->uuid('operation_key')->unique();
            $table->unsignedInteger('quantity_units');
            $table->json('assessment');
            $table->foreignId('inventory_movement_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->string('cancellation_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['rule_id', 'closed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('picking_replenishments');
        Schema::dropIfExists('picking_replenishment_rules');
    }
};
