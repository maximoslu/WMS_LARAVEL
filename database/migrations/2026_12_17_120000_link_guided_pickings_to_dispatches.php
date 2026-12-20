<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guided_pickings', function (Blueprint $table): void {
            $table->foreignId('goods_dispatch_id')->nullable()->unique()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('guided_pickings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('goods_dispatch_id');
        });
    }
};
