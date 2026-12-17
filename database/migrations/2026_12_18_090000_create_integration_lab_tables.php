<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 100);
            $table->char('token_hash', 64)->unique();
            $table->json('scopes');
            $table->text('webhook_secret')->nullable();
            $table->boolean('simulate_failure')->default(false);
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('integration_operations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('connection_id')->constrained('integration_connections')->restrictOnDelete();
            $table->string('kind', 24);
            $table->string('request_key', 100);
            $table->string('external_id', 100)->nullable();
            $table->char('fingerprint', 64);
            $table->json('payload');
            $table->json('result')->nullable();
            $table->json('history')->nullable();
            $table->string('status', 16);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->boolean('manual_retry')->default(false);
            $table->timestamp('available_at');
            $table->string('last_error', 64)->nullable();
            $table->foreignId('order_id')->nullable()->constrained('merchandise_requests')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['connection_id', 'kind', 'request_key'], 'u10_operation_key_unique');
            $table->unique(['connection_id', 'kind', 'external_id'], 'u10_external_id_unique');
            $table->index(['status', 'available_at', 'id'], 'u10_ready_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_operations');
        Schema::dropIfExists('integration_connections');
    }
};
