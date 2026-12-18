<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cross_dock_links', function (Blueprint $table): void {
            $table->index(['merchandise_request_line_id', 'receipt_movement_id'], 'cross_dock_line_receipt');
            $table->uuid('operation_key')->nullable()->unique();
        });
        Schema::table('cross_dock_links', function (Blueprint $table): void {
            $table->dropUnique(['merchandise_request_line_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('cross_dock_links')->select('merchandise_request_line_id')
            ->groupBy('merchandise_request_line_id')->havingRaw('COUNT(*) > 1')->first()) {
            throw new RuntimeException('Hay líneas con varias recepciones vinculadas. La reversión perdería su trazabilidad.');
        }

        if (DB::table('cross_dock_links')->whereNotNull('operation_key')->exists()) {
            throw new RuntimeException('Hay claves de operación de recepciones vinculadas. Conserva el esquema para permitir los reintentos.');
        }

        Schema::table('cross_dock_links', function (Blueprint $table): void {
            $table->unique('merchandise_request_line_id');
        });
        Schema::table('cross_dock_links', function (Blueprint $table): void {
            $table->dropIndex('cross_dock_line_receipt');
            $table->dropUnique(['operation_key']);
            $table->dropColumn('operation_key');
        });
    }
};
