<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packing_profiles', function (Blueprint $table): void {
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->primary(['client_id', 'warehouse_id']);
            $table->boolean('enabled')->default(false);
            $table->text('instructions')->nullable();
        });
        Schema::create('packing_jobs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('merchandise_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->uuid('preparation_key')->unique();
            $table->foreignId('goods_dispatch_id')->nullable()->constrained()->restrictOnDelete();
            $table->json('lines');
            $table->text('instructions')->nullable();
            $table->string('state', 16)->default('pending');
            $table->foreignId('packed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('packed_at')->nullable();
            $table->foreignId('handed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('handed_at')->nullable();
            $table->timestamps();
            $table->index(['client_id', 'warehouse_id', 'state']);
        });
        Schema::create('packing_parcels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('packing_job_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->uuid('operation_key')->unique();
            $table->char('fingerprint', 64);
            $table->string('code', 36)->unique();
            $table->string('packaging', 20);
            $table->unsignedInteger('weight_g');
            $table->unsignedInteger('length_mm');
            $table->unsignedInteger('width_mm');
            $table->unsignedInteger('height_mm');
            $table->json('contents');
            $table->string('evidence_mime', 20)->nullable();
            $table->longText('evidence')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        if (DB::table('packing_jobs')->exists()) {
            throw new LogicException('Conserva el historial de packing antes de revertir.');
        }
        Schema::dropIfExists('packing_parcels');
        Schema::dropIfExists('packing_jobs');
        Schema::dropIfExists('packing_profiles');
    }
};
