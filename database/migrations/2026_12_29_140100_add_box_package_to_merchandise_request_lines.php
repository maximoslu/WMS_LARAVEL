<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchandise_request_lines', function (Blueprint $table): void {
            $table->json('box_package')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('merchandise_request_lines')->whereNotNull('box_package')->exists()) {
            throw new RuntimeException('Hay pedidos con conversiones de caja registradas.');
        }

        Schema::table('merchandise_request_lines', function (Blueprint $table): void {
            $table->dropColumn('box_package');
        });
    }
};
