<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transport_vehicles', function (Blueprint $table): void {
            $table->id();
            $table->string('plate', 20)->unique();
            $table->string('vehicle_type', 20);
            $table->string('owner_name', 180);
            $table->string('owner_tax_id', 30)->nullable();
            $table->boolean('monge')->default(false);
            $table->unsignedSmallInteger('pallet_capacity')->nullable();
            $table->unsignedInteger('payload_kg')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        foreach (config('transport.monge_vehicles', []) as $plate => $type) {
            DB::table('transport_vehicles')->insert([
                'plate' => $plate, 'vehicle_type' => $type,
                'owner_name' => config('deca.carriers.monge.name', 'Transportes Monge'),
                'owner_tax_id' => config('deca.carriers.monge.tax_id') ?: null,
                'monge' => true, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_vehicles');
    }
};
