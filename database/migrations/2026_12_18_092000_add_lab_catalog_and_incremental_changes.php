<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('integration_connections', function (Blueprint $table): void {
            $table->string('provider', 24)->default('erp_lab');
            $table->string('store_code', 80)->nullable();
            $table->string('store_name', 100)->nullable();
            $table->boolean('sync_enabled')->default(false);
            $table->timestamp('last_synced_at')->nullable();
            $table->unique(['client_id', 'store_code'], 'u10_client_store_unique');
        });

        Schema::create('integration_shop_variants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('connection_id')->constrained('integration_connections')->restrictOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->string('external_sku', 100);
            $table->string('line_type', 12);
            $table->unsignedBigInteger('simulated_available')->nullable();
            $table->unsignedBigInteger('last_discrepancy')->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->timestamps();
            $table->unique(['connection_id', 'external_sku'], 'u10_shop_variant_unique');
        });

        Schema::create('integration_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('connection_id')->constrained('integration_connections')->restrictOnDelete();
            $table->string('topic', 16);
            $table->unsignedBigInteger('entity_id');
            $table->char('fingerprint', 64);
            $table->json('payload');
            $table->timestamp('observed_at');
            $table->index(['connection_id', 'topic', 'entity_id', 'id'], 'u10_change_topic_index');
        });
    }

    public function down(): void
    {
        // MySQL can replace the implicit foreign-key index with the composite unique index.
        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)
            && ! Schema::hasIndex('integration_connections', ['client_id'])) {
            Schema::table('integration_connections', function (Blueprint $table): void {
                $table->index('client_id', 'integration_connections_client_id_foreign');
            });
        }

        Schema::dropIfExists('integration_changes');
        Schema::dropIfExists('integration_shop_variants');
        Schema::table('integration_connections', function (Blueprint $table): void {
            $table->dropUnique('u10_client_store_unique');
            $table->dropColumn(['provider', 'store_code', 'store_name', 'sync_enabled', 'last_synced_at']);
        });
    }
};
