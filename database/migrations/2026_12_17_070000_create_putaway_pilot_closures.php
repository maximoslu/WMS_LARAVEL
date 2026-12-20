<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('putaway_pilot_closures', function (Blueprint $table): void {
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->primary(['client_id', 'warehouse_id']);
            $table->foreignId('closed_by')->constrained('users')->restrictOnDelete();
            $table->uuid('operation_key');
            $table->text('reason');
            $table->timestamp('closed_at');
        });
    }

    public function down(): void
    {
        if (DB::table('putaway_pilot_closures')->exists()) {
            throw new RuntimeException('Conserva el registro auditado antes de revertir el esquema.');
        }

        Schema::dropIfExists('putaway_pilot_closures');
    }
};
