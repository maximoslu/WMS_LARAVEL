<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dispatch_manifest_shipments', function (Blueprint $table): void {
            $table->foreignId('carrier_user_id')->nullable()->constrained('users')->restrictOnDelete();
        });
        Schema::create('dispatch_delivery_incidents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dispatch_manifest_shipment_id')->constrained(indexName: 'dispatch_incidents_shipment_fk')->restrictOnDelete();
            $table->foreignId('reported_by')->constrained('users')->restrictOnDelete();
            $table->uuid('operation_key');
            $table->string('category', 24);
            $table->text('details');
            $table->timestamp('created_at');
            $table->unique(['dispatch_manifest_shipment_id', 'operation_key'], 'dispatch_incidents_operation_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('dispatch_delivery_incidents')->exists()
            || DB::table('dispatch_manifest_shipments')->whereNotNull('carrier_user_id')->exists()) {
            throw new LogicException('Conserva las asignaciones e incidencias antes de revertir.');
        }
        Schema::dropIfExists('dispatch_delivery_incidents');
        Schema::table('dispatch_manifest_shipments', fn (Blueprint $table) => $table->dropConstrainedForeignId('carrier_user_id'));
    }
};
