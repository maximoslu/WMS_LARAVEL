<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_plan_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('scenario', 64)->default('');
            $table->unsignedInteger('version');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->json('geometry');
            $table->timestamp('created_at');
            $table->unique(['warehouse_id', 'scenario', 'version'], 'warehouse_plan_version_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_plan_revisions');
    }
};
