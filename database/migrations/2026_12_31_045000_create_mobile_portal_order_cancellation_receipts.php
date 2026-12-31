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
            throw new RuntimeException('Los comprobantes móviles de cancelación de pedidos requieren el MySQL de laboratorio identificado.');
        }

        Schema::create('mobile_portal_order_cancellation_receipts', function (Blueprint $table): void {
            $table->uuid('operation_key')->primary();
            $table->foreignId('actor_id')->constrained('users', indexName: 'mobile_order_cancellation_actor_fk')->restrictOnDelete();
            $table->foreignId('client_id')->constrained(indexName: 'mobile_order_cancellation_client_fk')->restrictOnDelete();
            $table->foreignId('merchandise_request_id')->constrained(indexName: 'mobile_order_cancellation_order_fk')->restrictOnDelete();
            $table->foreignId('audit_log_id')->nullable()->unique('mobile_order_cancellation_audit_uq')
                ->constrained(indexName: 'mobile_order_cancellation_audit_fk')->restrictOnDelete();
            $table->string('order_reference');
            $table->char('fingerprint', 64);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Los comprobantes móviles de cancelación de pedidos se conservan.');
    }
};
