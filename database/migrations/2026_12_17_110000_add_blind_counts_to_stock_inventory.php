<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table): void {
            $table->char('inventory_abc', 1)->nullable();
        });

        Schema::table('stock_inventory_sessions', function (Blueprint $table): void {
            $table->string('mode', 16)->default('verification')->index();
            $table->foreignId('counter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recounter_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('stock_inventory_count_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_inventory_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_inventory_location_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_pallet_id')->nullable()->constrained()->nullOnDelete();
            $table->json('identity');
            $table->unsignedInteger('expected_units');
            $table->string('stock_signature', 64);
            $table->string('state', 16)->default('first');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->unsignedBigInteger('movement_id')->nullable();
            $table->timestamps();
            $table->index(['stock_inventory_session_id', 'state'], 'inventory_count_session_state_idx');
        });

        Schema::create('stock_inventory_readings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_inventory_count_line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('version');
            $table->unsignedTinyInteger('round');
            $table->unsignedInteger('physical_units');
            $table->json('scans');
            $table->timestamps();
            $table->unique(['stock_inventory_count_line_id', 'version', 'round'], 'inventory_reading_pass_unique');
        });

        Schema::create('stock_inventory_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('scope');
            $table->unsignedSmallInteger('interval_days');
            $table->date('next_date')->index();
            $table->boolean('active')->default(true);
            $table->string('last_result')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_inventory_schedules');
        Schema::dropIfExists('stock_inventory_readings');
        Schema::dropIfExists('stock_inventory_count_lines');
        Schema::table('stock_inventory_sessions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('counter_id');
            $table->dropConstrainedForeignId('recounter_id');
            $table->dropIndex(['mode']);
            $table->dropColumn('mode');
        });
        Schema::table('items', function (Blueprint $table): void {
            $table->dropColumn('inventory_abc');
        });
    }
};
