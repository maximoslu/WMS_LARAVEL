<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_experience_publications', function (Blueprint $table): void {
            $table->id();
            $table->date('publication_date')->unique();
            $table->string('reflection', 320)->nullable();
            $table->string('slogan', 140)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_experience_publications');
    }
};
