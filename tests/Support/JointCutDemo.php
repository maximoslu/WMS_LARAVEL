<?php

namespace Tests\Support;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\IntegrationConnection;
use App\Models\IntegrationOperation;
use App\Models\Item;
use App\Models\Location;
use App\Models\PortalCase;
use App\Models\ReturnCase;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehousePlanRevision;
use App\Services\ClientPortal\PortalReports;
use App\Services\DailyOperations\LogisticsBilling;
use App\Services\Integrations\IntegrationQueue;
use App\Services\WarehouseVisual\PlanGeometry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class JointCutDemo
{
    public static function connect(User $admin, Client $client): IntegrationConnection
    {
        return IntegrationConnection::query()->create([
            'client_id' => $client->id,
            'actor_id' => $admin->id,
            'name' => 'ERP ficticio · Recorrido Ubika',
            'token_hash' => hash('sha256', Str::random(48)),
            'scopes' => IntegrationConnection::SCOPES,
            'webhook_secret' => Str::random(64),
            'simulate_failure' => true,
            'expires_at' => now()->addDays(7),
        ]);
    }

    public static function exerciseIntegration(IntegrationConnection $connection, GoodsDispatch $dispatch, Item $item): void
    {
        $queue = app(IntegrationQueue::class);
        $order = $queue->enqueue($connection, IntegrationOperation::ORDER, 'pedido-corte-3', 'ERP-CONJUNTO-01', [
            'service_level' => 'standard_24h',
            'lines' => [['item_id' => $item->id, 'line_type' => 'unit', 'quantity' => 1]],
        ]);
        $label = $queue->enqueue($connection, IntegrationOperation::LABEL, 'etiqueta-corte-3', (string) $dispatch->id, [
            'dispatch_id' => $dispatch->id,
        ]);
        $queue->work(20);
        Carbon::withTestNow(now()->addSeconds(31), fn () => $queue->work(20));
        if ($order->fresh()->status !== IntegrationOperation::SUCCEEDED
            || $label->fresh()->status !== IntegrationOperation::SUCCEEDED
            || $label->fresh()->attempts !== 2) {
            throw new RuntimeException('Falta el pedido ERP o el reintento de la etiqueta simulada.');
        }
    }

    public static function createPortalExample(User $customer, User $admin, ReturnCase $return): void
    {
        $customer->forceFill(['portal_team_manager' => true])->save();
        User::factory()->create([
            'client_id' => $customer->client_id, 'role_id' => $customer->role_id,
            'name' => 'Delegada de informes de ensayo', 'email' => 'delegada@conjunto-wms.test',
            'portal_permissions' => ['reports'],
        ]);
        $case = PortalCase::query()->create([
            'public_id' => (string) Str::uuid(), 'client_id' => $customer->client_id,
            'opened_by' => $customer->id, 'assigned_to' => $admin->id, 'subject' => 'Seguimiento de devolución de ensayo',
            'category' => 'question', 'status' => 'in_progress', 'return_public_id' => $return->public_id,
        ]);
        $case->messages()->create(['author_id' => $customer->id, 'from_staff' => false, 'body' => '¿Se ha revisado la unidad devuelta?']);
        $case->messages()->create(['author_id' => $admin->id, 'from_staff' => true, 'body' => 'La inspección está registrada y queda pendiente la decisión.']);
        app(PortalReports::class)->generate($customer, ['stock', 'activity']);
    }

    public static function createWarehousePlan(User $admin, Warehouse $warehouse): void
    {
        $locations = Location::query()->where('warehouse_id', $warehouse->id)->orderBy('id')->get();
        $features = [];
        foreach ($locations as $position => $location) {
            $features[] = [
                'type' => 'slot', 'label' => $location->code, 'location_id' => $location->id,
                'x' => 1000 + ($position % 6) * 1450, 'y' => 1400 + intdiv($position, 6) * 2600,
                'z' => 0, 'width' => 1150, 'depth' => 1400, 'height' => 1600,
            ];
        }
        $plan = app(PlanGeometry::class)->validate([
            'width' => 10600, 'depth' => max(7000, 1600 + (int) ceil(count($features) / 6) * 2600),
            'height' => 6200, 'source' => 'Geometría ficticia del cuarto corte', 'features' => $features,
        ], $locations->modelKeys());
        WarehousePlanRevision::query()->create([
            'warehouse_id' => $warehouse->id, 'scenario' => '', 'version' => 1,
            'created_by' => $admin->id, 'geometry' => $plan,
        ]);
    }

    public static function createBillingExample(User $admin): void
    {
        ['client' => $client] = LogisticsBillingFixture::make();
        $month = LogisticsBillingFixture::MONTH.'-01';
        $billing = app(LogisticsBilling::class);
        $extra = DB::table('billing_services')->insertGetId([
            'code' => 'REETIQUETADO', 'name' => 'Reetiquetado', 'source' => 'extra', 'unit' => 'hour',
        ]);
        foreach (LogisticsBillingFixture::rates() as $code => $data) {
            $service = DB::table('billing_services')->where('code', $code)->sole();
            $billing->addRate($client, $service, $data + [
                'valid_from' => $month, 'minimum' => '0', 'round_step' => '0,001', 'surcharge' => '0',
            ], $admin);
        }
        $billing->addExtra($client, DB::table('billing_services')->find($extra), [
            'performed_on' => '2026-11-19', 'operation_key' => (string) Str::uuid(), 'quantity' => '1,25',
            'reference' => 'PARTE-ATLAS-007', 'evidence' => 'Reetiquetado ficticio de laboratorio.',
        ], $admin);
        $billing->refresh($client, $month, $admin);
        $draft = $billing->preview($client, $month);
        if ($draft['total'] !== 13949 || $draft['issues'] !== 0 || count($draft['rows']) !== 34) {
            throw new RuntimeException('La preliquidación ficticia de Atlas no coincide con 34 operaciones y 139,49 €.');
        }
    }
}
