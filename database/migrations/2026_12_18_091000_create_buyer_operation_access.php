<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_buyer_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('operation_id')->unique()->constrained('integration_operations')->restrictOnDelete();
            $table->char('buyer_ref_hash', 64);
            $table->char('token_hash', 64)->unique();
            $table->boolean('can_request_return')->default(false);
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('integration_buyer_returns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('grant_id')->constrained('integration_buyer_grants')->restrictOnDelete();
            $table->foreignId('dispatch_id')->constrained('goods_dispatches')->restrictOnDelete();
            $table->foreignId('return_case_id')->nullable()->unique()->constrained('return_cases')->restrictOnDelete();
            $table->uuid('public_id')->unique();
            $table->uuid('request_key');
            $table->char('fingerprint', 64);
            $table->string('reason', 32);
            $table->text('comment')->nullable();
            $table->timestamps();
            $table->unique(['grant_id', 'request_key'], 'buyer_return_request_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_buyer_returns');
        Schema::dropIfExists('integration_buyer_grants');
    }
};
