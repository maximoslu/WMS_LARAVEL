<?php

use App\Models\GuidedPickingLine;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guided_pickings', function (Blueprint $table): void {
            $table->foreignId('continued_from_id')->nullable()->constrained('guided_pickings')->restrictOnDelete();
            $table->index(['merchandise_request_id', 'cancelled_at', 'id'], 'picking_order_runs');
        });

        Schema::create('guided_picking_shortages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('guided_picking_line_id')->unique()->constrained()->restrictOnDelete();
            $table->string('reference', 50)->unique();
            $table->unsignedBigInteger('client_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_line_id');
            $table->unsignedBigInteger('item_id');
            $table->unsignedBigInteger('location_id')->nullable();
            $table->unsignedBigInteger('stock_pallet_id')->nullable();
            $table->unsignedInteger('missing_units');
            $table->unsignedInteger('released_units')->default(0);
            $table->text('reason');
            $table->unsignedBigInteger('confirmed_by');
            $table->timestamp('created_at');
            $table->timestamp('reconciled_at')->nullable();
            $table->index(['stock_pallet_id', 'reconciled_at'], 'picking_shortage_stock');
        });

        // Older laboratory receipts carry the same evidence in the step and its observations.
        GuidedPickingLine::query()->whereColumn('picked_units', '<', 'planned_units')->with('picking.task')
            ->chunkById(100, function ($lines): void {
                $steps = DB::table('operational_task_steps')->whereIn('id', $lines->pluck('operational_task_step_id'))->get()->keyBy('id');
                foreach ($lines as $line) {
                    $step = $steps[$line->operational_task_step_id];
                    $task = $line->picking->task;
                    DB::table('guided_picking_shortages')->insert([
                        'guided_picking_line_id' => $line->id, 'reference' => 'PICK-SHORT-'.$line->id,
                        'client_id' => $task->client_id, 'warehouse_id' => $task->warehouse_id, 'order_id' => $task->source_id,
                        'order_line_id' => $line->merchandise_request_line_id, 'item_id' => $line->plan['item_id'],
                        'location_id' => isset($line->observation['location']) ? $line->plan['location_id'] : null,
                        'stock_pallet_id' => $line->stock_pallet_id,
                        'missing_units' => $line->planned_units - $line->picked_units,
                        'reason' => $line->observation['shortage'], 'confirmed_by' => $step->confirmed_by,
                        'created_at' => $step->confirmed_at,
                    ]);
                }
            });
    }

    public function down(): void
    {
        // MySQL can use the order lookup index to support the original foreign key.
        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)
            && ! Schema::hasIndex('guided_pickings', ['merchandise_request_id'])) {
            Schema::table('guided_pickings', function (Blueprint $table): void {
                $table->index('merchandise_request_id', 'guided_pickings_merchandise_request_id_foreign');
            });
        }

        Schema::dropIfExists('guided_picking_shortages');
        Schema::table('guided_pickings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('continued_from_id');
            $table->dropIndex('picking_order_runs');
        });
    }
};
