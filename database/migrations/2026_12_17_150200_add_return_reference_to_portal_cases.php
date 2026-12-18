<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_cases', function (Blueprint $table): void {
            $table->uuid('return_public_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('portal_cases', function (Blueprint $table): void {
            $table->dropIndex(['return_public_id']);
            $table->dropColumn('return_public_id');
        });
    }
};
