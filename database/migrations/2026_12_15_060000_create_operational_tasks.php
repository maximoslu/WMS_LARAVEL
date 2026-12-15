<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operational_task_scopes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->boolean('enabled');
            $table->timestamps();
            $table->unique(['user_id', 'client_id', 'warehouse_id'], 'op_task_scope_unique');
        });

        Schema::create('operational_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('kind', 40);
            $table->string('source_type', 20);
            $table->unsignedBigInteger('source_id');
            $table->string('occurrence', 80);
            $table->uuid('creation_key')->unique();
            $table->unsignedTinyInteger('priority');
            $table->string('status', 20);
            $table->unsignedInteger('version');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['client_id', 'warehouse_id', 'kind', 'source_type', 'source_id', 'occurrence'], 'op_task_occurrence_unique');
            $table->index(['client_id', 'warehouse_id', 'priority', 'created_at'], 'op_task_scope_queue');
            $table->index(['assignee_id', 'status'], 'op_task_assignee_status');
        });

        Schema::create('operational_task_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('operational_task_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('kind', 20);
            $table->string('instruction');
            $table->unsignedBigInteger('source_ref')->nullable();
            $table->boolean('required');
            $table->string('status', 20);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('evidence_type', 24)->nullable();
            $table->unsignedBigInteger('evidence_id')->nullable();
            $table->json('evidence')->nullable();
            $table->unique(['operational_task_id', 'position'], 'op_task_step_position');
            $table->unique(['evidence_type', 'evidence_id'], 'op_task_evidence_unique');
        });

        Schema::create('operational_task_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('operational_task_id')->constrained()->restrictOnDelete();
            $table->foreignId('operational_task_step_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->uuid('operation_key');
            $table->char('fingerprint', 64);
            $table->string('action', 24);
            $table->string('previous_status', 20)->nullable();
            $table->string('new_status', 20);
            $table->unsignedBigInteger('previous_assignee_id')->nullable();
            $table->unsignedBigInteger('new_assignee_id')->nullable();
            $table->text('reason')->nullable();
            $table->uuid('correlation_id');
            $table->json('result');
            $table->timestamp('created_at');
            $table->unique(['operational_task_id', 'operation_key'], 'op_task_event_operation');
        });
    }

    public function down(): void
    {
        if (DB::table('operational_tasks')->exists() || DB::table('operational_task_scopes')->exists()) {
            throw new RuntimeException('Conserva las tareas e historiales al revertir el código.');
        }
        Schema::dropIfExists('operational_task_events');
        Schema::dropIfExists('operational_task_steps');
        Schema::dropIfExists('operational_tasks');
        Schema::dropIfExists('operational_task_scopes');
    }
};
