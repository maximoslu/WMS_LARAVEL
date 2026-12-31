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
            throw new RuntimeException('Los comprobantes de envío móvil requieren el MySQL de laboratorio identificado.');
        }

        Schema::create('mobile_portal_draft_submit_receipts', function (Blueprint $table): void {
            $table->uuid('operation_key')->primary();
            $table->unsignedBigInteger('actor_id');
            $table->unsignedBigInteger('client_id');
            $table->unsignedBigInteger('merchandise_request_id');
            $table->char('version', 64);
            $table->uuid('correlation_id');
            $table->string('order_reference', 120)->nullable();
            $table->text('schedule_warning')->nullable();
            $table->timestamp('completed_at')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Los comprobantes de envío de borrador se conservan.');
    }
};
