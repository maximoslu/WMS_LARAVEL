<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mobile_sessions', function (Blueprint $table): void {
            $table->boolean('lab_inbound_alert_consent')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('mobile_sessions', function (Blueprint $table): void {
            $table->dropColumn('lab_inbound_alert_consent');
        });
    }
};
