<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guided_pickings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('merchandise_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('operational_task_id')->unique()->constrained()->restrictOnDelete();
            $table->uuid('preparation_uuid')->unique();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('handed_off_at')->nullable();
            $table->json('handoff')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('review_note')->nullable();
            $table->timestamps();
        });

        Schema::create('guided_picking_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('guided_picking_id')->constrained()->restrictOnDelete();
            $table->foreignId('operational_task_step_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('merchandise_request_line_id');
            $table->unsignedBigInteger('stock_reservation_id')->nullable()->index();
            $table->unsignedBigInteger('stock_pallet_id')->nullable()->index();
            $table->unsignedInteger('planned_units');
            $table->unsignedInteger('picked_units')->nullable();
            $table->json('plan');
            $table->json('observation')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guided_picking_lines');
        Schema::dropIfExists('guided_pickings');
    }
};
