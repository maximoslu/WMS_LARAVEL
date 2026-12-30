<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('installation_id', 128);
            $table->char('installation_hash', 64);
            $table->string('platform', 8);
            $table->unsignedInteger('factor_version');
            $table->char('password_stamp', 64);
            $table->char('access_hash', 64)->unique();
            $table->char('previous_access_hash', 64)->nullable()->index();
            $table->char('refresh_hash', 64)->unique();
            $table->timestamp('access_expires_at');
            $table->timestamp('refresh_expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'installation_hash']);
        });

        Schema::create('mobile_mfa_challenges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('challenge_hash', 64)->unique();
            $table->string('installation_id', 128);
            $table->string('platform', 8);
            $table->unsignedInteger('factor_version');
            $table->char('password_stamp', 64);
            $table->timestamp('expires_at');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_mfa_challenges');
        Schema::dropIfExists('mobile_sessions');
    }
};
