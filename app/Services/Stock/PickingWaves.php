<?php

namespace App\Services\Stock;

use App\Models\Location;
use App\Models\LocationCodeAlias;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTask;
use App\Models\OperationalTaskStep;
use App\Models\PickingWave;
use App\Models\PickingWaveEvent;
use App\Models\PickingWaveOrder;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OperationalTasks\TaskAccess;
use App\Services\OperationalTasks\TaskCommands;
use App\Support\Locations\LocationCode;
use App\Support\WmsLineType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PickingWaves
{
    public function __construct(private readonly TaskAccess $access, private readonly GuidedPicking $picking) {}

    public static function enabled(): bool
    {
        return GuidedPicking::enabled() && config('wms.picking_waves_laboratory');
    }

    public function locations(int $warehouse): Collection
    {
        return Location::query()->where('warehouse_id', $warehouse)->where('active', true)
            ->whereNotNull('zone')->where('zone', '<>', '')
            ->whereNotIn('id', DB::table('pilot_location_write_guards')->select('location_id'))
            ->with('warehouse')->orderBy('zone')->orderBy('code')->get();
    }

    public function create(User $user, array $data): PickingWave
    {
        abort_unless(self::enabled(), 404);
        $actor = $this->access->actor($user);
        abort_unless($actor->canAccessRole(Role::ADMINISTRACION), 403);
        $client = (int) $data['client_id'];
        $warehouse = (int) $data['warehouse_id'];
        $operator = (int) $data['operator_id'];
        $stationId = (int) $data['consolidation_location_id'];
        $capacity = (int) $data['capacity'];
        $zone = trim($data['starting_zone']);
        $cart = strtoupper(trim($data['cart']));
        $cutoff = $data['cutoff_date'];
        $key = strtolower($data['operation_key']);
        $orderIds = array_map('intval', $data['order_ids']);
        sort($orderIds, SORT_NUMERIC);
        $fingerprint = $this->fingerprint([$actor->id, $client, $warehouse, $operator, $stationId, $capacity, $zone, $cart, $cutoff, $orderIds]);

        $this->check($capacity >= 1 && count($orderIds) >= 1 && count($orderIds) <= $capacity
            && count(array_unique($orderIds)) === count($orderIds), 'Asigna una cubeta por pedido dentro de la capacidad del carro.');
        abort_unless($this->access->allows($actor, $client, $warehouse), 404);

        return DB::transaction(function () use ($key, $fingerprint, $orderIds, $client, $warehouse, $operator, $stationId, $capacity, $zone, $cart, $cutoff, $actor): PickingWave {
            // Reserve the cart after taking the same order locks as ordinary picking.
            $orders = MerchandiseRequest::query()->where('client_id', $client)->whereKey($orderIds)
                ->orderBy('id')->lockForUpdate()->get();
            abort_unless($orders->count() === count($orderIds), 404);
            Warehouse::query()->lockForUpdate()->findOrFail($warehouse);
            abort_unless($this->access->allows($actor, $client, $warehouse, lock: true), 404);

            $previous = PickingWave::query()->where('operation_key', $key)->lockForUpdate()->first();
            if ($previous !== null) {
                abort_unless(hash_equals($previous->fingerprint, $fingerprint), 409, 'El envío ya pertenece a otra oleada.');

                return $previous;
            }

            $busy = PickingWave::query()->where('warehouse_id', $warehouse)->where('cart', $cart)
                ->whereHas('orders.picking', fn ($query) => $query->whereNull('cancelled_at')
                    ->whereHas('task', fn ($task) => $task->where('status', '<>', OperationalTask::CLOSED)))
                ->lockForUpdate()->first(['id']);
            $this->check($busy === null, 'El carro aún tiene una oleada abierta en esta nave.');
            $locations = $this->locations($warehouse)->keyBy('id');
            $station = $locations->get($stationId);
            $this->check($station !== null && $locations->contains('zone', $zone), 'Selecciona la zona de inicio y un puesto activo en esta nave.');

            $wave = PickingWave::query()->create([
                'client_id' => $client, 'warehouse_id' => $warehouse, 'created_by' => $actor->id,
                'consolidation_location_id' => $stationId, 'operation_key' => $key, 'fingerprint' => $fingerprint,
                'cutoff_date' => $cutoff, 'starting_zone' => $zone, 'cart' => $cart, 'capacity' => $capacity,
            ]);

            foreach ($orders as $index => $order) {
                $this->check($order->requested_date?->toDateString() === $cutoff,
                    'Selecciona pedidos con fecha solicitada igual al corte.');
                $run = $this->picking->create($actor, $order->id, $warehouse, $operator, (string) Str::uuid());
                $lines = $run->lines()->orderBy('operational_task_step_id')->get();
                $this->check($lines->every(fn ($line) => $line->plan['mode'] === WmsLineType::UNIT),
                    'La oleada en cubetas admite pedidos de unidades.');
                $physical = $lines->filter(fn ($line) => $line->stock_reservation_id !== null);
                $this->check($physical->isNotEmpty()
                    && $physical->every(fn ($line) => $locations->has($line->plan['location_id']))
                    && $locations->get($physical->first()->plan['location_id'])->zone === $zone,
                    'Cada pedido debe tener una reserva en la zona de inicio y ubicaciones activas con zona.');
                $wave->orders()->create([
                    'guided_picking_id' => $run->id,
                    'tote' => 'CUB-'.$wave->id.'-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
                ]);
            }

            return $wave;
        }, 3);
    }

    public function instruction(OperationalTask $task, ?OperationalTaskStep $step): ?array
    {
        $member = $this->member($task);

        return $member ? $this->describe($task, $step, $member, $this->latest($member)) : null;
    }

    public function record(OperationalTask $task, User $actor, string $sessionHash, array $data): array
    {
        abort_unless(self::enabled(), 404);
        $member = $this->member($task);
        abort_unless($member !== null, 404);
        $assignment = app(TaskCommands::class)->assignment($task, $actor, $sessionHash);
        $assignmentId = strtolower($data['assignment_id']);
        abort_unless($assignment['status'] === 'current' && $assignment['id'] === $assignmentId, 409, 'Recupera la asignación desde esta PDA.');

        $key = strtolower($data['operation_key']);
        $tote = strtoupper(trim($data['tote']));
        $locationCode = LocationCode::normalize($data['location']);
        $reference = strtoupper(trim($data['order_reference'] ?? ''));
        $fingerprint = $this->fingerprint([$actor->id, $assignmentId, (int) $data['version'], $tote, $locationCode, $reference]);
        $previous = PickingWaveEvent::query()->where('picking_wave_order_id', $member->id)
            ->where('operation_key', $key)->lockForUpdate()->first();
        if ($previous !== null) {
            abort_unless(hash_equals($previous->fingerprint, $fingerprint), 409, 'El comprobante corresponde a otra lectura.');

            return ['wave_event_id' => $previous->id, 'operation_key' => $key];
        }

        abort_unless($task->status === OperationalTask::IN_PROGRESS && $task->version === (int) $data['version'], 409, 'Actualiza la tarea antes de registrar la lectura.');
        $task->setRelation('steps', $task->steps()->lockForUpdate()->get());
        $this->lockCart($member, $task);
        $step = $task->nextStep();
        $detail = $this->describe($task, $step, $member, $this->latest($member, lock: true), lock: true);
        $required = $detail['required'];
        abort_unless(in_array($required, ['zone', 'consolidation'], true), 409, 'Actualiza la tarea para revisar la próxima lectura.');
        $this->check($tote === $member->tote, 'La cubeta leída pertenece a otro pedido.');
        $this->check($detail['location_code'] === $locationCode
            || LocationCodeAlias::owner($task->warehouse_id, $locationCode) === $detail['location_id'], 'Lee el código de la ubicación indicada.');
        $this->check($required !== 'consolidation' || $detail['order'] === $reference, 'El pedido leído no corresponde a esta cubeta.');

        $event = PickingWaveEvent::query()->create([
            'picking_wave_order_id' => $member->id, 'actor_id' => $actor->id,
            'operational_task_step_id' => $step?->id, 'location_id' => $detail['location_id'],
            'operation_key' => $key, 'assignment_id' => $assignmentId, 'fingerprint' => $fingerprint,
            'kind' => $required, 'zone' => $detail['zone'], 'location_code' => $locationCode,
            'order_reference' => $required === 'consolidation' ? $reference : null,
            'prepared_units' => $detail['prepared_units'] ?? null, 'pending_units' => $detail['pending_units'] ?? null,
        ]);

        return ['wave_event_id' => $event->id, 'operation_key' => $key];
    }

    public function assertAllowed(OperationalTask $task, string $action): void
    {
        $member = $this->member($task);
        if ($member === null) {
            return;
        }

        abort_unless(self::enabled(), 409, 'La operativa de oleadas está desactivada. Conserva la cubeta bajo custodia.');
        $step = $task->nextStep();
        if ($action === 'start_step') {
            $wave = $this->lockCart($member, $task);
            $detail = $this->describe($task, $step, $member, $this->latest($member, lock: true), lock: true);
            abort_if($detail['required'] === 'unavailable', 409, 'La ubicación o la operativa de oleadas no está disponible.');
            abort_if($detail['required'] === 'zone', 409, 'Coteja la cubeta y su ubicación antes de iniciar el paso.');
            $wave->update(['active_task_id' => $task->id]);
        } elseif ($action === 'close') {
            abort_unless($step === null && $this->latest($member, lock: true)?->kind === 'consolidation',
                409, 'Faltan componentes por comprobar o confirmar la cubeta en consolidación.');
        }
    }

    public function releaseCart(OperationalTask $task): void
    {
        $member = $this->member($task);
        if ($member !== null) {
            $this->lockCart($member, $task)->update(['active_task_id' => null]);
        }
    }

    private function lockCart(PickingWaveOrder $member, OperationalTask $task): PickingWave
    {
        // The task row is locked by the caller. Never acquire a second task lock here.
        $wave = PickingWave::query()->lockForUpdate()->findOrFail($member->picking_wave_id);
        abort_if($wave->active_task_id !== null && $wave->active_task_id !== $task->id,
            409, 'El carro tiene un paso físico pendiente en otra cubeta. Comprueba esa tarea antes de continuar.');

        return $wave;
    }

    private function member(OperationalTask $task): ?PickingWaveOrder
    {
        if ($task->source_type !== GuidedPicking::SOURCE) {
            return null;
        }

        return PickingWaveOrder::query()->whereHas('picking', fn ($query) => $query
            ->where('operational_task_id', $task->id)->whereNull('cancelled_at'))->with(['wave', 'picking.order'])->first();
    }

    private function latest(PickingWaveOrder $member, bool $lock = false): ?PickingWaveEvent
    {
        return PickingWaveEvent::query()->where('picking_wave_order_id', $member->id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->latest('id')->first();
    }

    private function describe(OperationalTask $task, ?OperationalTaskStep $step, PickingWaveOrder $member, ?PickingWaveEvent $latest, bool $lock = false): array
    {
        $detail = [
            'id' => $member->picking_wave_id, 'cart' => $member->wave->cart, 'tote' => $member->tote,
            'order' => $member->picking->order->referenceCode(), 'required' => null,
        ];
        if ($task->status === OperationalTask::CLOSED || ($step !== null && ($step->kind !== 'physical' || $step->status !== 'pending'))) {
            return $detail;
        }

        $locationId = $step === null ? $member->wave->consolidation_location_id : $this->picking->step($task, $step)->plan['location_id'];
        $location = Location::query()->where('warehouse_id', $task->warehouse_id)->where('active', true)
            ->whereNotIn('id', DB::table('pilot_location_write_guards')->select('location_id'))->with('warehouse')
            ->when($lock, fn ($query) => $query->sharedLock())->find($locationId);
        if (! self::enabled() || $location === null || blank($location->zone)) {
            return array_replace($detail, ['required' => 'unavailable']);
        }

        if ($step !== null) {
            $detail['required'] = $latest?->zone !== $location->zone || $latest?->assignment_id !== $task->assignment_id ? 'zone' : null;
        } else {
            $detail['required'] = $latest?->kind === 'consolidation' ? null : 'consolidation';
            $lines = $member->picking->lines()->get(['picked_units', 'planned_units']);
            $detail['prepared_units'] = (int) $lines->sum('picked_units');
            $detail['pending_units'] = (int) $lines->sum('planned_units') - $detail['prepared_units'];
        }

        return $detail + ['zone' => $location->zone, 'location_id' => $location->id,
            'location_code' => $location->code, 'location_label' => $location->fullDisplayLabel()];
    }

    private function check(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['wave' => $message]);
        }
    }

    private function fingerprint(array $values): string
    {
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }
}
