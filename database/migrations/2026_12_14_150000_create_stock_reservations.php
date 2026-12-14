<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table): void {
            $table->timestamp('stock_reservations_enabled_at')->nullable();
        });

        Schema::create('stock_reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('merchandise_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('merchandise_request_line_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('stock_pallet_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('logistic_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('remaining_units');
            $table->json('serials')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['stock_pallet_id', 'remaining_units']);
            $table->index(['expires_at', 'remaining_units']);
        });

        Schema::create('stock_reservation_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_reservation_id')->constrained()->restrictOnDelete();
            $table->foreignId('merchandise_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('goods_dispatch_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('reverts_event_id')->nullable()->unique('stock_reservation_reversal_unique');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('operation_key', 100);
            $table->string('fingerprint', 64);
            $table->string('event', 20);
            $table->unsignedInteger('before_units');
            $table->unsignedInteger('after_units');
            $table->string('reason', 255)->nullable();
            $table->json('details');
            $table->timestamp('created_at');

            $table->unique(['merchandise_request_id', 'operation_key'], 'stock_reservation_operation_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('stock_reservations')->exists()) {
            throw new RuntimeException('Conserva las reservas y su historial al revertir la versión.');
        }

        Schema::dropIfExists('stock_reservation_events');
        Schema::dropIfExists('stock_reservations');
        Schema::table('clients', function (Blueprint $table): void {
            $table->dropColumn('stock_reservations_enabled_at');
        });
    }
};
