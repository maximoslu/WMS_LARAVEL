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
            throw new RuntimeException('Los recibos móviles solo se migran en el MySQL de laboratorio identificado.');
        }

        Schema::create('mobile_operation_receipts', function (Blueprint $table): void {
            $table->uuid('operation_key')->primary();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('operation', 60);
            $table->unsignedBigInteger('subject_id');
            $table->char('fingerprint', 64);
            $table->uuid('correlation_id');
            $table->timestamp('completed_at')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La persistencia de recibos se conserva en el laboratorio.');
    }
};
