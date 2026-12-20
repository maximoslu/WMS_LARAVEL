<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->json('portal_permissions')->nullable();
            $table->boolean('portal_team_manager')->default(false);
            $table->boolean('portal_notices_enabled')->default(true);
        });

        Schema::create('portal_cases', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject', 160);
            $table->string('category', 24);
            $table->string('status', 24)->default('open');
            $table->timestamps();
            $table->index(['client_id', 'updated_at']);
        });

        Schema::create('portal_case_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('portal_case_id')->constrained()->restrictOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('from_staff');
            $table->text('body');
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name', 180)->nullable();
            $table->timestamps();
        });

        Schema::create('portal_report_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('cadence', 12);
            $table->json('report_types');
            $table->timestamp('next_due_at')->index();
            $table->timestamps();
        });

        Schema::create('portal_report_runs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->timestamp('scheduled_for')->nullable();
            $table->json('report_types');
            $table->string('path');
            $table->timestamps();
            $table->unique(['user_id', 'scheduled_for']);
        });

        Schema::create('portal_team_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_team_invitations');
        Schema::dropIfExists('portal_report_runs');
        Schema::dropIfExists('portal_report_schedules');
        Schema::dropIfExists('portal_case_messages');
        Schema::dropIfExists('portal_cases');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['portal_permissions', 'portal_team_manager', 'portal_notices_enabled']);
        });
    }
};
