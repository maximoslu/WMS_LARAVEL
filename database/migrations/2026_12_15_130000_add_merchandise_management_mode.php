<?php

use App\Enums\MerchandiseManagementMode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table): void {
            $table->string('merchandise_management_mode', 24)->default(MerchandiseManagementMode::Pallets->value);
            $table->string('unit_managed_sku_prefix', 100)->nullable();
        });

        Schema::table('items', function (Blueprint $table): void {
            $table->string('merchandise_management_mode', 24)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('items', fn (Blueprint $table) => $table->dropColumn('merchandise_management_mode'));
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn(['merchandise_management_mode', 'unit_managed_sku_prefix']));
    }
};
