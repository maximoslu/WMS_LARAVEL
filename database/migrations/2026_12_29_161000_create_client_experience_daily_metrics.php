<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_experience_daily_metrics', function (Blueprint $table): void {
            $table->date('day');
            $table->string('metric', 32);
            $table->unsignedBigInteger('samples')->default(0);
            $table->unsignedBigInteger('total')->default(0);
            $table->primary(['day', 'metric']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_experience_daily_metrics');
    }
};
