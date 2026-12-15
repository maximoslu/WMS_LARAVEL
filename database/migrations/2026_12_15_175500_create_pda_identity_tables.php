<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pda_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('registered_by')->constrained('users')->restrictOnDelete();
            $table->string('label', 80);
            $table->char('device_hash', 64)->unique();
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->timestamp('attempts_expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('pda_pins', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('pin_hash');
            $table->unsignedInteger('generation');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'client_id', 'warehouse_id'], 'pda_pin_user_scope_unique');
        });

        Schema::create('pda_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pda_device_id')->constrained()->restrictOnDelete();
            $table->foreignId('pda_pin_id')->constrained()->restrictOnDelete();
            $table->char('session_hash', 64)->unique();
            $table->char('browser_session_hash', 64);
            $table->unsignedInteger('pin_generation');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('pda_pin_attempts', function (Blueprint $table): void {
            $table->char('account_hash', 64)->primary();
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->timestamp('expires_at');
        });
    }

    public function down(): void
    {
        if (DB::table('pda_devices')->exists() || DB::table('pda_pins')->exists()) {
            throw new RuntimeException('Conserva el historial de identidad y dispositivos PDA al revertir el código.');
        }

        Schema::dropIfExists('pda_pin_attempts');
        Schema::dropIfExists('pda_sessions');
        Schema::dropIfExists('pda_pins');
        Schema::dropIfExists('pda_devices');
    }
};
