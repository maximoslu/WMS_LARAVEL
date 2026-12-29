<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_experience_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('points')->default(0);
            $table->boolean('gamification_enabled')->default(true);
            $table->boolean('show_progress')->default(true);
            $table->boolean('show_reflection')->default(true);
            $table->boolean('animations')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'client_id'], 'experience_profile_owner_unique');
        });

        Schema::create('client_experience_awards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('profile_id')->constrained('client_experience_profiles')->cascadeOnDelete();
            $table->string('action', 40);
            $table->char('source_key', 64);
            $table->unsignedSmallInteger('points');
            $table->date('earned_on');
            $table->timestamp('earned_at');
            $table->unique(['profile_id', 'action', 'source_key'], 'experience_award_source_unique');
            $table->index(['profile_id', 'action', 'earned_on'], 'experience_award_day_idx');
        });

        Schema::create('client_experience_achievements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('profile_id')->constrained('client_experience_profiles')->cascadeOnDelete();
            $table->string('achievement_key', 48);
            $table->json('snapshot');
            $table->timestamp('earned_at');
            $table->unique(['profile_id', 'achievement_key'], 'experience_achievement_unique');
        });

        Schema::create('client_experience_configurations', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->json('settings');
            $table->timestamp('updated_at')->nullable();
        });

        DB::table('client_experience_configurations')->insert(['id' => 1, 'settings' => '{}']);
    }

    public function down(): void
    {
        if (DB::table('client_experience_profiles')->exists()
            || DB::table('client_experience_configurations')->whereNotNull('updated_at')->exists()) {
            throw new RuntimeException('Hay preferencias o progreso de G2. Conserva sus datos al revertir el código.');
        }

        Schema::dropIfExists('client_experience_configurations');
        Schema::dropIfExists('client_experience_achievements');
        Schema::dropIfExists('client_experience_awards');
        Schema::dropIfExists('client_experience_profiles');
    }
};
