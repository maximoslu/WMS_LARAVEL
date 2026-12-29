<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbound_notice_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inbound_notice_id')->unique()->constrained()->restrictOnDelete();
            $table->date('expected_on');
            $table->unsignedBigInteger('pending_units');
            $table->string('priority', 16);
            $table->timestamp('opened_at');
            $table->timestamp('acknowledged_at')->nullable();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('inbound_notice_alerts')->exists()) {
            throw new RuntimeException('Hay alertas registradas. Conserva su historial y revierte el código mediante el despliegue.');
        }

        Schema::dropIfExists('inbound_notice_alerts');
    }
};
