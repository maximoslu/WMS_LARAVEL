<?php

use App\Support\Mobile\MobileLabBoundary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $inMemoryTest = app()->environment('testing')
            && config('database.default') === 'sqlite'
            && config('database.connections.sqlite.database') === ':memory:'
            && blank(config('database.connections.sqlite.url'));

        if (! $inMemoryTest && ! MobileLabBoundary::hasMarkedSchema()) {
            throw new RuntimeException('Este cambio únicamente admite el esquema Mobile de laboratorio identificado.');
        }

        Schema::table('mobile_operation_receipts', function (Blueprint $table): void {
            $table->foreignId('inventory_movement_id')->nullable()->unique()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Los recibos y sus vínculos de auditoría se conservan.');
    }
};
