<?php

namespace Database\Seeders;

use App\Models\GoodsReceipt;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskCommands;
use App\Support\Mobile\MobileLabBoundary;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class MobileTaskLabSeeder extends Seeder
{
    public function run(TaskCommands $commands): void
    {
        if (! MobileLabBoundary::allowsDatabase()) {
            throw new RuntimeException('Este seeder solo admite la conexión MySQL exclusiva del laboratorio móvil.');
        }
        $boundary = DB::selectOne(
            'SELECT lab_id, server_uuid = @@server_uuid AS valid_server FROM mobile_lab_boundary WHERE id = 1',
        );
        if ($boundary?->lab_id !== 'wms-mobile-lab' || (int) $boundary->valid_server !== 1) {
            throw new RuntimeException('La instancia o la marca del esquema móvil no es válida.');
        }

        $run = getenv('WMS_MOBILE_TASK_FIXTURE_RUN');
        if (! is_string($run) || preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $run) !== 1) {
            throw new RuntimeException('Falta el identificador de ejecución sintético de la tarea.');
        }

        $actor = User::query()->where('email', 'direccion@mobile-lab.test')->sole();
        $receipt = GoodsReceipt::query()->where('receipt_number', 'MOB-AURORA-ENT-01')->sole();
        $warehouse = Warehouse::query()->where('code', 'N90101')->where('client_id', $receipt->client_id)->sole();
        $new = $commands->create($actor, [
            'operation_key' => $run,
            'client_id' => $receipt->client_id,
            'warehouse_id' => $warehouse->id,
            'kind' => 'cotejo_recepcion',
            'source_type' => 'receipt',
            'source_id' => $receipt->id,
            'occurrence' => 'mobile-lab-'.$run,
            'priority' => 'high',
            'steps' => [[
                'kind' => 'check',
                'instruction' => 'Cotejo documental de recepción sintética de laboratorio.',
                'required' => true,
            ]],
        ]);

        $this->command->line('mobile-task-fixture:'.(int) $new['task_id']);
    }
}
