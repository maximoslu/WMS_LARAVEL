<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_services', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->string('source', 20);
            $table->string('unit', 20);
        });
        Schema::create('billing_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('billing_service_id')->constrained()->restrictOnDelete();
            $table->date('valid_from');
            $table->string('unit', 20);
            $table->unsignedInteger('price_ticks');
            $table->unsignedInteger('minimum_milli');
            $table->unsignedInteger('step_milli');
            $table->unsignedSmallInteger('surcharge_bps');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['client_id', 'billing_service_id', 'valid_from'], 'billing_rate_version');
        });
        Schema::create('billing_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->date('month');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 1000)->nullable();
            $table->longText('snapshot')->nullable();
            $table->unique(['client_id', 'month']);
        });
        Schema::create('billing_operations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('billing_period_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('billing_service_id')->constrained()->restrictOnDelete();
            $table->string('source_key', 90);
            $table->date('performed_on');
            $table->string('reference', 160);
            $table->json('measures');
            $table->string('evidence', 1000)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->timestamp('superseded_at')->nullable();
            $table->unique(['client_id', 'source_key']);
        });

        DB::table('billing_services')->insert([
            ['code' => 'RECEPTION', 'name' => 'Recepción', 'source' => 'receipt', 'unit' => 'pallet'],
            ['code' => 'STORAGE', 'name' => 'Almacenaje', 'source' => 'storage', 'unit' => 'pallet_day'],
            ['code' => 'PICKING', 'name' => 'Preparación', 'source' => 'picking', 'unit' => 'unit'],
            ['code' => 'DISPATCH', 'name' => 'Expedición y transporte', 'source' => 'dispatch', 'unit' => 'movement'],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_operations');
        Schema::dropIfExists('billing_periods');
        Schema::dropIfExists('billing_rates');
        Schema::dropIfExists('billing_services');
    }
};
