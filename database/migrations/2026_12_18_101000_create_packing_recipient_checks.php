<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packing_recipient_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_delivery_recipient_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('configured_by')->constrained('users')->restrictOnDelete();
            $table->json('rules');
            $table->timestamps();
            $table->unique(['warehouse_id', 'client_delivery_recipient_id'], 'packing_recipient_rules_scope');
        });
        Schema::table('packing_jobs', fn (Blueprint $table) => $table->json('recipient_rules')->nullable());
        Schema::create('packing_recipient_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('packing_parcel_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_delivery_recipient_id')->constrained()->restrictOnDelete();
            $table->foreignId('checked_by')->constrained('users')->restrictOnDelete();
            $table->string('customer_label', 120);
            $table->string('profile_fingerprint', 64);
            $table->json('snapshot');
            $table->timestamp('created_at');
            $table->unique(['client_id', 'customer_label']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('packing_recipient_checks');
        Schema::table('packing_jobs', fn (Blueprint $table) => $table->dropColumn('recipient_rules'));
        Schema::dropIfExists('packing_recipient_rules');
    }
};
