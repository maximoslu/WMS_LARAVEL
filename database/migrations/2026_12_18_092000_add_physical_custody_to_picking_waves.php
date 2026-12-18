<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('picking_waves', function (Blueprint $table): void {
            $table->foreignId('active_task_id')->nullable()->constrained('operational_tasks')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('picking_waves', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('active_task_id');
        });
    }
};
