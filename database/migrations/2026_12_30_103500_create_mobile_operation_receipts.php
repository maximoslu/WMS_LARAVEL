<?php

use App\Support\Mobile\MobileLabBoundary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')
            && getenv('WMS_QA_MOBILE_ADDITIVE') === '1'
            && config('database.default') === 'sqlite'
            && config('database.connections.sqlite.database') === ':memory:'
            && blank(config('database.connections.sqlite.url'))) {
            // El paquete móvil no modifica el esquema efímero de regresión general.
            return;
        }

        if (! MobileLabBoundary::allowsDatabase()
            || ! DB::table('mobile_lab_boundary')->where('id', 1)->where('lab_id', 'wms-mobile-lab')
                ->whereRaw('server_uuid = @@server_uuid')->exists()) {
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
