<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('return_cases', function (Blueprint $table): void {
            $table->uuid('portal_request_key')->nullable();
            $table->unique(['client_id', 'portal_request_key'], 'returns_portal_request_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('return_cases')->whereNotNull('portal_request_key')->exists()) {
            throw new RuntimeException('Conserva las claves idempotentes de solicitudes de devolución ya registradas.');
        }
        Schema::table('return_cases', function (Blueprint $table): void {
            $table->dropUnique('returns_portal_request_unique');
            $table->dropColumn('portal_request_key');
        });
    }
};
