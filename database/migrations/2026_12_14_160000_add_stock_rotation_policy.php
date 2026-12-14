<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table): void {
            $table->string('stock_rotation_policy', 8)->nullable();
        });

        Schema::table('goods_dispatches', function (Blueprint $table): void {
            $table->json('stock_rotation_confirmation')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('clients')->whereNotNull('stock_rotation_policy')->exists()
            || DB::table('goods_dispatches')->whereNotNull('stock_rotation_confirmation')->exists()) {
            throw new RuntimeException('Conserva la configuración y las confirmaciones de rotación al revertir el código.');
        }

        Schema::table('goods_dispatches', function (Blueprint $table): void {
            $table->dropColumn('stock_rotation_confirmation');
        });

        Schema::table('clients', function (Blueprint $table): void {
            $table->dropColumn('stock_rotation_policy');
        });
    }
};
