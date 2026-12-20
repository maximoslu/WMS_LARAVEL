<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('picking_replenishment_rules', function (Blueprint $table): void {
            $table->foreignId('managed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('operator_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('automatic')->default(false);
        });

        Schema::table('picking_replenishments', function (Blueprint $table): void {
            $table->foreignId('operator_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('pda_device_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->uuid('start_key')->nullable();
            $table->uuid('confirmation_key')->nullable();
            $table->string('start_reading', 64)->nullable();
            $table->string('confirmation_reading', 64)->nullable();
            $table->string('physical_fingerprint', 64)->nullable();
            $table->string('incident_reason', 500)->nullable();
            $table->index(['operator_id', 'closed_at'], 'picking_replenishments_operator_status');
        });
    }

    public function down(): void
    {
        Schema::table('picking_replenishments', function (Blueprint $table): void {
            $table->dropForeign(['operator_id']);
            $table->dropIndex('picking_replenishments_operator_status');
            $table->dropColumn('operator_id');
            $table->dropConstrainedForeignId('pda_device_id');
            $table->dropColumn(['started_at', 'start_key', 'confirmation_key', 'start_reading', 'confirmation_reading', 'physical_fingerprint', 'incident_reason']);
        });

        Schema::table('picking_replenishment_rules', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('managed_by');
            $table->dropConstrainedForeignId('operator_id');
            $table->dropColumn('automatic');
        });
    }
};
