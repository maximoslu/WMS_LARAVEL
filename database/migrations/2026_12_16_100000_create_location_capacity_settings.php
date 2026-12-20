<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('location_capacity_settings', function (Blueprint $table): void {
            $table->foreignId('location_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('facts');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('location_capacity_settings');
    }
};
