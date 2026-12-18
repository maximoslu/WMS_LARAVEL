<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_workspaces', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('lab_name', 100);
            $table->string('device_label', 40);
            $table->json('modules');
            $table->json('scenario_items')->nullable();
            $table->boolean('recognitions_enabled')->default(false);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->unique(['client_id', 'warehouse_id'], 'training_scope_unique');
        });

        Schema::create('training_progress', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('training_workspaces')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('lesson', 40);
            $table->unsignedSmallInteger('lesson_version');
            $table->unsignedSmallInteger('step')->default(0);
            $table->unsignedInteger('revision')->default(0);
            $table->unsignedInteger('corrections')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'user_id', 'lesson', 'lesson_version'], 'training_lesson_unique');
        });

        Schema::create('training_import_previews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('training_workspaces')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->uuid('public_id')->unique();
            $table->unsignedInteger('workspace_revision');
            $table->json('rows');
            $table->json('errors');
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();
        });

        Schema::create('training_goals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('training_workspaces')->restrictOnDelete();
            $table->string('activity', 32);
            $table->unsignedSmallInteger('target');
            $table->timestamps();
            $table->unique(['workspace_id', 'activity'], 'training_goal_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_goals');
        Schema::dropIfExists('training_import_previews');
        Schema::dropIfExists('training_progress');
        Schema::dropIfExists('training_workspaces');
    }
};
