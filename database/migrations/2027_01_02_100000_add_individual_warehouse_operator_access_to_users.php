<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable()->change();
            $table->string('username', 64)->nullable()->unique();
            $table->boolean('must_change_password')->default(false);
            $table->unsignedBigInteger('operator_session_version')->default(0);
        });
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('username')->exists()) {
            throw new RuntimeException('Conserva las cuentas y la identidad de los operarios al revertir el código.');
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'must_change_password', 'operator_session_version']);
            $table->string('email')->nullable(false)->change();
        });
    }
};
