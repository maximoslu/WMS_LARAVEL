<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchandise_requests', function (Blueprint $table): void {
            $table->string('portal_reference', 64)->nullable();
            $table->unique(['client_id', 'portal_reference']);
        });
    }

    public function down(): void
    {
        Schema::table('merchandise_requests', function (Blueprint $table): void {
            $table->dropUnique(['client_id', 'portal_reference']);
            $table->dropColumn('portal_reference');
        });
    }
};
