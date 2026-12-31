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
            throw new RuntimeException('Los recibos de cancelación de Agenda solo se migran en el MySQL de laboratorio identificado.');
        }

        Schema::create('mobile_portal_booking_cancellation_receipts', function (Blueprint $table): void {
            $table->uuid('operation_key')->primary();
            $table->foreignId('actor_id')->constrained('users', indexName: 'mbl_booking_cancel_actor_fk')->restrictOnDelete();
            $table->foreignId('client_id')->constrained(indexName: 'mbl_booking_cancel_client_fk')->restrictOnDelete();
            $table->foreignId('booking_id')->constrained(indexName: 'mbl_booking_cancel_booking_fk')->restrictOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained(indexName: 'mbl_booking_cancel_warehouse_fk')->restrictOnDelete();
            $table->char('fingerprint', 64);
            $table->timestamp('completed_at')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Los recibos de cancelación de Agenda se conservan en el laboratorio.');
    }
};
