<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_academy_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('module', 80);
            $table->unsignedInteger('revision')->default(0);
            $table->boolean('passed_in_attempt')->default(false);
            $table->boolean('challenge_in_attempt')->default(false);
            $table->timestamp('assessment_passed_at')->nullable();
            $table->timestamp('challenge_completed_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'client_id', 'module'], 'client_academy_member_module_unique');
        });

        Schema::create('client_academy_editions', function (Blueprint $table): void {
            $table->string('module', 80)->primary();
            $table->json('content');
            $table->boolean('published')->default(true);
            $table->boolean('challenge_published')->default(true);
            $table->timestamp('publish_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_academy_editions');
        Schema::dropIfExists('client_academy_attempts');
    }
};
