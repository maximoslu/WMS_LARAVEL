<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchandise_requests', function (Blueprint $table): void {
            $table->date('requested_delivery_date')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('merchandise_requests')->whereNotNull('requested_delivery_date')->exists()) {
            throw new RuntimeException('Hay fechas solicitadas registradas. Revierte el código y conserva la columna.');
        }

        Schema::table('merchandise_requests', function (Blueprint $table): void {
            $table->dropColumn('requested_delivery_date');
        });
    }
};
