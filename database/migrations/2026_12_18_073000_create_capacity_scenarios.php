<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('capacity_scenarios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('name', 100);
            $table->json('assumptions');
            $table->json('projection');
            $table->timestamp('created_at');
            $table->index(['created_by', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('capacity_scenarios');
    }
};
