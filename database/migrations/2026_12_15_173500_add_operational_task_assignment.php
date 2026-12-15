<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operational_tasks', function (Blueprint $table): void {
            $table->uuid('assignment_id')->nullable();
            $table->char('assignment_session_hash', 64)->nullable();
            $table->timestamp('assignment_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('operational_tasks')->whereNotNull('assignment_id')->exists()
            || DB::table('operational_task_events')->whereIn('action', ['acquire', 'reconcile_step'])->exists()) {
            throw new RuntimeException('Conserva las asignaciones y su historial al revertir el código.');
        }

        Schema::table('operational_tasks', function (Blueprint $table): void {
            $table->dropColumn(['assignment_id', 'assignment_session_hash', 'assignment_expires_at']);
        });
    }
};
