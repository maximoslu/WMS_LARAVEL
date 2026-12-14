<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table): void {
            $table->json('catalog')->nullable();
        });

        Schema::create('item_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('value', 100);
            $table->string('value_key', 255);
            $table->string('kind', 16);
            $table->string('variant', 80)->nullable();
            $table->string('packaging', 80)->nullable();

            $table->unique(['client_id', 'value_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_codes');

        Schema::table('items', function (Blueprint $table): void {
            $table->dropColumn('catalog');
        });
    }
};
