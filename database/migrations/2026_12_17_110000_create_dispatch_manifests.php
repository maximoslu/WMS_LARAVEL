<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dispatch_transport_services', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('mode', 20);
            $table->string('carrier_name', 120)->nullable();
            $table->string('carrier_tax_id', 30)->nullable();
            $table->string('service', 100);
            $table->string('zone', 100);
            $table->string('timezone', 64);
            $table->time('cutoff_time');
            $table->json('working_days');
            $table->json('holidays');
            $table->timestamps();
        });

        Schema::create('dispatch_manifests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('transport_service_id')->constrained('dispatch_transport_services')->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->date('departure_date');
            $table->dateTime('cutoff_at');
            $table->string('vehicle_type', 20);
            $table->string('vehicle_plate', 20);
            $table->string('trailer_plate', 20)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('signed_name', 120)->nullable();
            $table->foreignId('signed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('signed_at')->nullable();
            $table->timestamps();
            $table->index(['client_id', 'warehouse_id', 'departure_date'], 'dispatch_manifests_scope_date');
        });

        Schema::create('dispatch_manifest_shipments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dispatch_manifest_id')->constrained()->restrictOnDelete();
            $table->foreignId('goods_dispatch_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->json('previous_transport');
            $table->string('delivered_to', 120)->nullable();
            $table->foreignId('delivered_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('delivered_at')->nullable();
            $table->timestamps();
        });

        Schema::create('dispatch_manifest_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dispatch_manifest_shipment_id')->constrained()->cascadeOnDelete();
            $table->string('code', 120)->unique();
            $table->string('kind', 20);
            $table->string('source_reference', 120);
            $table->unsignedInteger('quantity_units');
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('pda_device_id')->nullable()->constrained()->restrictOnDelete();
            $table->dateTime('verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispatch_manifest_units');
        Schema::dropIfExists('dispatch_manifest_shipments');
        Schema::dropIfExists('dispatch_manifests');
        Schema::dropIfExists('dispatch_transport_services');
    }
};
