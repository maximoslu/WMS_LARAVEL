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
            throw new RuntimeException('Los comprobantes móviles de respuestas de Administración requieren el MySQL de laboratorio identificado.');
        }

        Schema::create('mobile_admin_portal_case_reply_receipts', function (Blueprint $table): void {
            $table->uuid('operation_key')->primary();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('portal_case_id')->constrained()->restrictOnDelete();
            $table->foreignId('portal_case_message_id')->nullable()->unique('mobile_admin_case_reply_message_unique')
                ->constrained(indexName: 'mobile_admin_case_reply_message_fk')->restrictOnDelete();
            $table->char('fingerprint', 64);
            $table->string('case_state', 24)->nullable();
            $table->boolean('assigned_to_actor')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Los comprobantes móviles de respuestas de Administración se conservan.');
    }
};
