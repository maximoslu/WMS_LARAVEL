<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchandise_request_lines', fn (Blueprint $table) => $table->json('peak_origin')->nullable());
    }

    public function down(): void
    {
        Schema::table('merchandise_request_lines', fn (Blueprint $table) => $table->dropColumn('peak_origin'));
    }
};
