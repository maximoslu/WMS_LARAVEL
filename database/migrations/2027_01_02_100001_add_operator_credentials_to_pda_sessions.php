<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pda_sessions', function (Blueprint $table): void {
            $table->unsignedBigInteger('pda_pin_id')->nullable()->change();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('operator_session_version')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('pda_sessions')->whereNotNull('user_id')->exists()) {
            throw new RuntimeException('Conserva el historial de sesiones de los operarios al revertir el código.');
        }

        Schema::table('pda_sessions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn('operator_session_version');
            $table->unsignedBigInteger('pda_pin_id')->nullable(false)->change();
        });
    }
};
