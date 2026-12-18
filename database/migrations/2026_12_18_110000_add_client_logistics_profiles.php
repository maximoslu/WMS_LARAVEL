<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table): void {
            $table->json('logistics_preparation')->nullable();
        });
        Schema::table('merchandise_request_lines', function (Blueprint $table): void {
            $table->json('logistics_authorization')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('merchandise_request_lines', fn (Blueprint $table) => $table->dropColumn('logistics_authorization'));
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn('logistics_preparation'));
    }
};
