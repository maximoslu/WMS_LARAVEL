<?php

namespace App\Services\Stock;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\MerchandiseRequest;
use App\Models\OrderProcessVersion;
use App\Models\PickingWaveOrder;
use App\Models\Role;
use App\Models\User;
use App\Services\OperationalTasks\TaskAccess;
use App\Support\Stock\ShelfLife;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OrderProcesses
{
    public const TEMPLATES = [
        'standard' => 'Estándar', 'waves' => 'Oleadas', 'zones' => 'Zonas',
        'expiry' => 'Caducidad', 'serial' => 'Serie', 'crossdock' => 'Cross-docking',
    ];

    public const STEPS = [
        'quality' => 'Calidad', 'verification' => 'Verificación', 'consolidation' => 'Consolidación',
        'weighing' => 'Pesaje', 'packing' => 'Packing', 'manifest' => 'Manifiesto',
    ];

    public function __construct(private readonly TaskAccess $access) {}

    public static function enabled(): bool
    {
        return app()->environment('local', 'testing') && config('wms.order_process_laboratory');
    }

    public function publish(User $user, int $client, int $warehouse, string $template, array $steps): OrderProcessVersion
    {
        $actor = $this->admin($user, $client, $warehouse);
        $ordered = array_values(array_intersect(array_keys(self::STEPS), $steps));
        $this->check(isset(self::TEMPLATES[$template]) && $ordered === $steps
            && (! in_array('consolidation', $steps, true) || in_array($template, ['waves', 'zones'], true))
            && (! in_array($template, ['waves', 'zones'], true) || in_array('consolidation', $steps, true)),
            'Revisa las etapas y su orden. Oleadas y zonas requieren consolidación.');

        return DB::transaction(function () use ($actor, $client, $warehouse, $template, $steps): OrderProcessVersion {
            Client::query()->lockForUpdate()->findOrFail($client);
            $versions = OrderProcessVersion::query()->where('client_id', $client)->where('warehouse_id', $warehouse)->where('template', $template);
            $last = $versions->latest('version')->lockForUpdate()->first();
            if ($last && $last->steps === $steps) {
                return $last;
            }

            return OrderProcessVersion::query()->create([
                'client_id' => $client, 'warehouse_id' => $warehouse, 'template' => $template,
                'version' => ($last?->version ?? 0) + 1, 'steps' => $steps, 'created_by' => $actor->id,
            ]);
        }, 3);
    }

    public function assign(User $user, OrderProcessVersion $version, int $orderId): void
    {
        $actor = $this->admin($user, $version->client_id, $version->warehouse_id);
        DB::transaction(function () use ($actor, $version, $orderId): void {
            $order = MerchandiseRequest::query()->where('client_id', $version->client_id)->lockForUpdate()->findOrFail($orderId);
            $existing = DB::table('order_process_assignments')->where('merchandise_request_id', $order->id)->lockForUpdate()->first();
            if ($existing) {
                abort_unless($existing->order_process_version_id === $version->id, 409, 'El pedido conserva su versión asignada.');

                return;
            }
            $this->check($order->status === MerchandiseRequest::STATUS_PENDING
                && ! $order->goodsDispatches()->exists() && ! GuidedPicking::activeForOrder($order->id),
                'Elige la versión antes de iniciar la preparación o generar un albarán.');
            DB::table('order_process_assignments')->insert(['merchandise_request_id' => $order->id,
                'order_process_version_id' => $version->id, 'assigned_by' => $actor->id, 'created_at' => now()]);
        }, 3);
    }

    public function assignment(int $orderId): ?object
    {
        return DB::table('order_process_assignments as assignment')->join('order_process_versions as version', 'version.id', '=', 'assignment.order_process_version_id')
            ->where('assignment.merchandise_request_id', $orderId)->first(['assignment.id', 'version.client_id', 'version.warehouse_id',
                'version.template', 'version.version', 'version.steps']);
    }

    public function checklist(GoodsDispatch $dispatch, object $assignment): array
    {
        $load = $this->fingerprint($dispatch);
        $steps = json_decode($assignment->steps, true, flags: JSON_THROW_ON_ERROR);
        $checks = DB::table('order_process_checks')->where('goods_dispatch_id', $dispatch->id)
            ->where('load_fingerprint', $load)->get()->keyBy('step');

        return ['steps' => $steps, 'checks' => $checks, 'next' => collect($steps)->first(fn ($step) => ! $checks->has($step)), 'load' => $load];
    }

    public function checkStep(User $user, int $dispatchId, array $data): void
    {
        abort_unless(self::enabled(), 404);
        DB::transaction(function () use ($user, $dispatchId, $data): void {
            $candidate = GoodsDispatch::query()->findOrFail($dispatchId);
            abort_unless($candidate->merchandise_request_id, 404);
            MerchandiseRequest::query()->lockForUpdate()->findOrFail($candidate->merchandise_request_id);
            $dispatch = GoodsDispatch::query()->lockForUpdate()->findOrFail($dispatchId);
            abort_if($dispatch->status !== GoodsDispatch::STATUS_PREPARING || $dispatch->hasStockApplied(), 409);
            $assignment = $this->assignment($dispatch->merchandise_request_id);
            abort_unless($assignment, 404);
            $actor = $this->access->actor($user);
            abort_unless($this->access->allows($actor, $assignment->client_id, $assignment->warehouse_id), 404);
            $checklist = $this->checklist($dispatch, $assignment);
            $step = $data['step'];
            abort_unless(hash_equals($checklist['load'], $data['load']), 409, 'La carga cambió. Vuelve a verificarla.');
            $existing = $checklist['checks']->get($step);
            if ($existing) {
                abort_unless($existing->evidence === trim($data['evidence'])
                    && (int) $existing->weight_g === (int) ($data['weight_g'] ?? 0), 409);

                return;
            }
            abort_unless($step === $checklist['next'], 409, 'Completa primero la etapa indicada.');
            $this->verifyStep($step, $dispatch, $assignment, $data);
            DB::table('order_process_checks')->insert([
                'order_process_assignment_id' => $assignment->id, 'goods_dispatch_id' => $dispatch->id,
                'checked_by' => $actor->id, 'step' => $step, 'load_fingerprint' => $checklist['load'],
                'evidence' => trim($data['evidence']), 'weight_g' => $data['weight_g'] ?? null, 'created_at' => now(),
            ]);
        }, 3);
    }

    public function guardDeparture(GoodsDispatch $dispatch): void
    {
        if ($dispatch->merchandise_request_id === null) {
            return;
        }
        $assignment = $this->assignment($dispatch->merchandise_request_id);
        if (! $assignment) {
            return;
        }
        $this->check($assignment->client_id === $dispatch->client_id, 'El proceso pertenece a otro cliente.');
        $loaded = $dispatch->lines()->with(['allocations.stockPallet.location', 'stockPallet.location'])->get()
            ->filter(fn ($line) => $line->loadedUnitsTotal() > 0);
        $this->check($loaded->isNotEmpty() && $loaded->every(function ($line) use ($assignment): bool {
            $batches = $line->allocations->isEmpty() ? collect([$line->stockPallet]) : $line->allocations->pluck('stockPallet');

            return $batches->every(fn ($batch) => $batch?->location?->warehouse_id === $assignment->warehouse_id);
        }), 'Coteja todas las partidas de la carga con la nave de la versión asignada.');
        $checklist = $this->checklist($dispatch, $assignment);
        $this->check($checklist['next'] === null, 'Completa el proceso de la versión asignada antes de expedir.');
        foreach ($checklist['checks'] as $step => $proof) {
            $this->verifyStep($step, $dispatch, $assignment, ['weight_g' => $proof->weight_g]);
        }
        if (in_array($assignment->template, ['expiry', 'serial'], true)) {
            $lines = $dispatch->lines()->with(['allocations.stockPallet.location', 'stockPallet.location'])->get();
            foreach ($lines->filter(fn ($line) => $line->loadedUnitsTotal() > 0) as $line) {
                $batches = $line->allocations->isEmpty() ? collect([$line->stockPallet]) : $line->allocations->pluck('stockPallet');
                $this->check($batches->isNotEmpty() && $batches->every(fn ($batch) => $batch
                    && $batch->location?->warehouse_id === $assignment->warehouse_id
                    && ($assignment->template === 'serial' ? $batch->serial_tracked
                        : ($batch->shelf_life['expiry'] ?? ShelfLife::UNKNOWN) !== ShelfLife::UNKNOWN)),
                    'La plantilla necesita lotes con caducidad registrada o partidas trazadas por serie en esta nave.');
            }
        }
        if ($assignment->template === 'crossdock') {
            app(CrossDocking::class)->guardDeparture($dispatch, $assignment->warehouse_id);
        }
    }

    private function verifyStep(string $step, GoodsDispatch $dispatch, object $assignment, array $data): void
    {
        $this->check($dispatch->hasConfirmedLoading(), 'Confirma todas las líneas de la carga antes de revisar su proceso.');
        $valid = match ($step) {
            'weighing' => (int) ($data['weight_g'] ?? 0) > 0,
            'consolidation' => PickingWaveOrder::query()->whereHas('picking', fn ($query) => $query->where('goods_dispatch_id', $dispatch->id)
                ->whereNotNull('handed_off_at')->whereHas('task', fn ($task) => $task->where('warehouse_id', $assignment->warehouse_id)))
                ->whereHas('latestEvent', fn ($event) => $event->where('kind', 'consolidation'))->exists(),
            'packing' => DB::table('packing_jobs')->where('goods_dispatch_id', $dispatch->id)->where('warehouse_id', $assignment->warehouse_id)
                ->where('state', 'handed')->exists(),
            'manifest' => DB::table('dispatch_manifest_shipments as shipment')->join('dispatch_manifests as manifest', 'manifest.id', '=', 'shipment.dispatch_manifest_id')
                ->where('shipment.goods_dispatch_id', $dispatch->id)->where('manifest.warehouse_id', $assignment->warehouse_id)
                ->whereNotNull('manifest.signed_at')->exists(),
            default => true,
        };
        $this->check($valid, 'Falta el comprobante operativo de '.self::STEPS[$step].'.');
    }

    private function fingerprint(GoodsDispatch $dispatch): string
    {
        $lines = $dispatch->lines()->with(['allocations' => fn ($query) => $query->orderBy('id')])->orderBy('id')->get();
        $load = $lines->map(fn (GoodsDispatchLine $line) => [
            $line->id, $line->lineType(), $line->confirmed_at?->toJSON(), $line->stock_pallet_id, $line->loadedUnitsTotal(),
            $line->allocations->map(fn ($allocation) => $allocation->only(['stock_pallet_id', 'lot', 'location_text', 'units_per_pallet',
                'loaded_pallets', 'loaded_partial_units', 'selected_peaks', 'serial_numbers', 'logistic_unit_codes'])),
        ]);

        return hash('sha256', json_encode($load, JSON_THROW_ON_ERROR));
    }

    private function admin(User $user, int $client, int $warehouse): User
    {
        abort_unless(self::enabled(), 404);
        $actor = $this->access->actor($user);
        abort_unless($actor->canAccessRole(Role::ADMINISTRACION) && $this->access->allows($actor, $client, $warehouse), 404);

        return $actor;
    }

    private function check(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['process' => $message]);
        }
    }
}
