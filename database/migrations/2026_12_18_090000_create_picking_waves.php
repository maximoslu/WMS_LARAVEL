<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('picking_waves', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('consolidation_location_id')->constrained('locations')->restrictOnDelete();
            $table->uuid('operation_key')->unique();
            $table->string('fingerprint', 64);
            $table->date('cutoff_date');
            $table->string('starting_zone', 120);
            $table->string('cart', 32);
            $table->unsignedSmallInteger('capacity');
            $table->timestamps();
            $table->index(['client_id', 'warehouse_id', 'id']);
            $table->index(['warehouse_id', 'cart']);
        });

        Schema::create('picking_wave_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('picking_wave_id')->constrained()->restrictOnDelete();
            $table->foreignId('guided_picking_id')->unique()->constrained()->restrictOnDelete();
            $table->string('tote', 48)->unique();
        });

        Schema::create('picking_wave_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('picking_wave_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('operational_task_step_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->uuid('operation_key');
            $table->uuid('assignment_id');
            $table->string('fingerprint', 64);
            $table->string('kind', 24);
            $table->string('zone', 120);
            $table->string('location_code', 120);
            $table->string('order_reference', 120)->nullable();
            $table->unsignedInteger('prepared_units')->nullable();
            $table->unsignedInteger('pending_units')->nullable();
            $table->timestamp('created_at');
            $table->unique(['picking_wave_order_id', 'operation_key'], 'picking_wave_event_operation');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('picking_wave_events');
        Schema::dropIfExists('picking_wave_orders');
        Schema::dropIfExists('picking_waves');
    }
};
