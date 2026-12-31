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
            throw new RuntimeException('Los recibos de recuento ciego requieren el MySQL de laboratorio identificado.');
        }

        Schema::create('mobile_blind_reading_receipts', function (Blueprint $table): void {
            $table->uuid('operation_key')->primary();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('count_id')->constrained('stock_inventory_sessions')->restrictOnDelete();
            $table->foreignId('line_id')->constrained('stock_inventory_count_lines')->restrictOnDelete();
            $table->foreignId('reading_id')->nullable()->unique()->constrained('stock_inventory_readings')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->unsignedTinyInteger('round');
            $table->string('state', 24);
            $table->char('fingerprint', 64);
            $table->uuid('correlation_id');
            $table->timestamp('completed_at');
            $table->unique(['line_id', 'version', 'round'], 'mobile_blind_reading_pass_unique');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Los recibos de recuento ciego se conservan en el laboratorio.');
    }
};
