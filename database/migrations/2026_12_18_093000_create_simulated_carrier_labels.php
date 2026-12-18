<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_carrier_labels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('connection_id')->constrained('integration_connections')->restrictOnDelete();
            $table->foreignId('goods_dispatch_id')->constrained()->restrictOnDelete();
            $table->foreignId('return_case_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('target_key', 40);
            $table->string('tracking', 80)->unique();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['goods_dispatch_id', 'target_key'], 'u10_carrier_target_unique');
        });

        DB::table('integration_operations')->where('kind', 'transport_label')->where('status', 'succeeded')
            ->select(['id', 'connection_id', 'result', 'created_at', 'updated_at'])->chunkById(100, function ($operations): void {
                foreach ($operations as $operation) {
                    $result = json_decode($operation->result ?? 'null', true);
                    if (($result['provider'] ?? null) !== 'maximo_lab' || ! isset($result['dispatch_id'], $result['tracking'])) {
                        continue;
                    }
                    $matchesClient = DB::table('goods_dispatches')
                        ->join('integration_connections', 'integration_connections.client_id', '=', 'goods_dispatches.client_id')
                        ->where('goods_dispatches.id', $result['dispatch_id'])->where('integration_connections.id', $operation->connection_id)->exists();
                    if ($matchesClient) {
                        DB::table('integration_carrier_labels')->insertOrIgnore([
                            'connection_id' => $operation->connection_id, 'goods_dispatch_id' => $result['dispatch_id'],
                            'target_key' => 'outbound', 'tracking' => $result['tracking'], 'created_at' => $operation->created_at, 'updated_at' => $operation->updated_at,
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_carrier_labels');
    }
};
