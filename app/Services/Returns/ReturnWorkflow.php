<?php

namespace App\Services\Returns;

use App\Models\GoodsDispatch;
use App\Models\GoodsReceiptLine;
use App\Models\ReturnCase;
use App\Models\ReturnLine;
use App\Models\Role;
use App\Models\User;
use App\Services\Stock\StockSerials;
use App\Support\Stock\LotNormalizer;
use App\Support\Stock\ShelfLife;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class ReturnWorkflow
{
    public function __construct(
        private readonly ReturnAccess $access,
        private readonly ReturnStock $stock,
        private readonly ReturnHeldInspection $heldInspection,
    ) {}

    public function create(User $actor, array $data): ReturnCase
    {
        $client = isset($data['client_id']) ? (int) $data['client_id'] : null;
        $warehouse = (int) $data['warehouse_id'];
        $this->access->authorize($actor, $client, $warehouse);
        $dispatch = $this->dispatch($client, $data['dispatch_id'] ?? null);
        $announced = $data['kind'] === 'announced';
        if ($announced && $dispatch === null) {
            $this->fail('Una devolución avisada requiere una expedición del cliente.');
        }
        $key = strtolower($data['operation_key']);
        $hash = $this->fingerprint($actor, 'create', $data);

        $case = ReturnCase::query()->firstOrCreate(['public_id' => $key], [
            'creation_hash' => $hash, 'client_id' => $client, 'warehouse_id' => $warehouse, 'goods_dispatch_id' => $dispatch?->id,
            'created_by' => $actor->id, 'kind' => $data['kind'], 'state' => $announced ? 'requested' : 'inspection',
            'external_reference' => $data['external_reference'] ?? null, 'reason' => $data['reason'],
            'arrived_at' => $announced ? null : now(), 'requires_client_decision' => (bool) ($data['requires_client_decision'] ?? false),
        ]);
        abort_unless(hash_equals($case->creation_hash, $hash), 409);

        return $case;
    }

    public function execute(
        User $actor,
        ReturnCase $case,
        string $action,
        array $data,
        ?UploadedFile $file = null,
        ?Closure $evidenceStored = null,
    ): void {
        $this->apply($actor, $case, $action, $data, $file, $evidenceStored);
    }

    public function reinspectHeld(User $actor, ReturnCase $case, string $lineId, string $reason, string $key, Closure $verify): void
    {
        $this->apply($actor, $case, 'inspect', [
            'operation_key' => $key, 'line_id' => $lineId, 'classification' => 'conforming', 'reason' => $reason,
        ], verifyHeld: $verify);
    }

    private function apply(
        User $actor,
        ReturnCase $case,
        string $action,
        array $data,
        ?UploadedFile $file = null,
        ?Closure $evidenceStored = null,
        ?Closure $verifyHeld = null,
    ): void {
        $fileHash = $file ? hash_file('sha256', $file->getPathname()) : null;
        if ($file && $fileHash === false) {
            $this->fail('No se pudo leer la evidencia.');
        }
        $key = strtolower($data['operation_key']);
        $hash = $this->fingerprint($actor, $action, $data + ['file_hash' => $fileHash]
            + ($verifyHeld === null ? [] : ['held_reinspection' => true]));
        $storedPath = null;
        try {
            DB::transaction(function () use ($actor, $case, $action, $data, $file, $fileHash, $hash, $key, &$storedPath, $evidenceStored, $verifyHeld): void {
                $case = ReturnCase::query()->lockForUpdate()->findOrFail($case->id);
                $manager = in_array($action, ['authorize', 'decline', 'identify', 'decide', 'close', 'client_decision', 'communicate'], true);
                $actor = $this->access->authorize($actor, $case->client_id, $case->warehouse_id, $manager ? Role::ADMINISTRACION : Role::ALMACEN, lock: true);
                $previous = $case->events()->where('operation_key', $key)->lockForUpdate()->first();
                if ($previous) {
                    abort_unless(hash_equals($previous->fingerprint, $hash), 409, 'Esa operación ya se registró con otros datos.');

                    return;
                }

                $line = isset($data['line_id']) ? $case->lines()->lockForUpdate()->findOrFail($data['line_id']) : null;
                $pendingHold = $case->state === 'closed' && (
                    ($line?->state === 'held' && in_array($action, ['inspect', 'decide'], true))
                    || ($action === 'client_decision' && $case->lines()->where('state', 'held')->lockForUpdate()->first(['id']))
                );
                abort_if(in_array($case->state, ['closed', 'declined'], true) && $action !== 'communicate' && ! $pendingHold, 409, 'El expediente está cerrado.');
                $before = $line?->only(['state', 'classification', 'expected_units', 'received_units', 'observations', 'defect', 'evidence_path', 'evidence_hash']);
                $details = [];
                $message = $data['reason'] ?? null;
                $visibility = 'internal';

                switch ($action) {
                    case 'authorize':
                        abort_if($case->authorized_at !== null || $case->client_id === null || $case->goods_dispatch_id === null, 409);
                        $case->update([
                            'authorized_at' => now(), 'state' => $case->arrived_at ? 'inspection' : 'authorized',
                            'requires_client_decision' => $case->requires_client_decision || ! empty($data['requires_client_decision']),
                        ]);
                        break;
                    case 'decline':
                        abort_if($case->arrived_at !== null || $case->authorized_at !== null, 409);
                        $case->update(['state' => 'declined', 'closed_at' => now()]);
                        break;
                    case 'identify':
                        abort_if($case->goods_dispatch_id !== null, 409, 'La expedición ya se identificó.');
                        $client = (int) $data['client_id'];
                        abort_if($case->client_id !== null && $case->client_id !== $client, 409);
                        $this->access->authorize($actor, $client, $case->warehouse_id, Role::ADMINISTRACION, lock: true);
                        $dispatch = $this->dispatch($client, $data['dispatch_id']);
                        $case->update(['client_id' => $client, 'goods_dispatch_id' => $dispatch->id]);
                        break;
                    case 'arrive':
                        abort_if($case->arrived_at !== null, 409);
                        $case->update(['arrived_at' => now(), 'state' => 'inspection']);
                        break;
                    case 'add_line':
                        $movement = isset($data['movement_id']) ? $this->stock->original($case, (int) $data['movement_id'], lock: true) : null;
                        $expected = (int) ($data['expected'] ?? 0);
                        if ($movement && $expected > $this->stock->requestableUnits(collect([$movement]), lock: true)->get($movement->id)) {
                            $this->fail('La cantidad prevista supera el saldo de la partida disponible para devolución.');
                        }
                        $description = $movement ? $movement->sku.' · '.$movement->lot : ($data['description'] ?? null);
                        if (blank($description)) {
                            $this->fail('Identifica el contenido o describe el bulto desconocido.');
                        }
                        $line = $case->lines()->create([
                            'description' => $description, 'inventory_movement_id' => $movement?->id,
                            'expected_units' => $expected, 'operation_key' => $key, 'creation_hash' => $hash,
                        ]);
                        break;
                    case 'link_line':
                        abort_unless($line && $line->inventory_movement_id === null && $line->goods_receipt_id === null
                            && ! in_array($line->state, ['rejected', 'accepted'], true), 409);
                        $movement = $this->stock->original($case, (int) $data['movement_id'], lock: true);
                        if ($line->expected_units > $this->stock->requestableUnits(collect([$movement]), lock: true)->get($movement->id)) {
                            $this->fail('La cantidad prevista supera el saldo de la partida disponible para devolución.');
                        }
                        $line->update(['inventory_movement_id' => $movement->id]);
                        break;
                    case 'receive':
                        abort_unless($case->arrived_at && $line?->state === 'expected', 409);
                        $received = (int) $data['received'];
                        $line->update(['received_units' => $received, 'state' => $received === 0 ? 'missing' : 'pending']);
                        break;
                    case 'split':
                        $details = $this->split($case, $line, (int) $data['expected'], (int) $data['received'], $key, $hash);
                        break;
                    case 'inspect':
                        abort_unless($line && in_array($line->state, ['pending', 'inspected', 'held'], true), 409);
                        if ($verifyHeld !== null) {
                            $hold = $this->heldInspection->requiresCurrentEvidence($case, $line);
                            $verifyHeld($case, $line, $hold);
                            $line->update(['classification' => 'conforming', 'defect' => $message, 'inspected_by' => $actor->id]);
                            $details = ['held_reinspection' => true, 'quarantine_id' => $hold->id, 'evidence_retained' => true];

                            break;
                        }

                        $observations = [
                            'lot' => LotNormalizer::normalize($data['lot'] ?? null),
                            'dates' => ShelfLife::fromInput($data),
                            'serials' => StockSerials::parse($data['serials'] ?? null, 'serials'),
                            'original_label' => filled($data['original_label'] ?? null) ? mb_strtoupper(trim($data['original_label'])) : null,
                            ...$this->packaging($line->received_units, $data),
                        ];
                        $oldObservations = ($line->observations ?? []) + ['original_label' => null, 'pallet_count' => null, 'peaks' => []];
                        if ($line->state === 'held' && $oldObservations != $observations) {
                            $this->fail('La partida en cuarentena conserva lote, fechas, series y composición. Reconcilia cualquier cambio antes de liberarla.');
                        }
                        $evidence = [];
                        if ($file) {
                            $storedPath ??= $file->store('return-inspections', 'local');
                            if (! is_string($storedPath)) {
                                throw new RuntimeException('No se pudo guardar la evidencia privada.');
                            }
                            $evidenceStored?->__invoke($storedPath);
                            $evidence = ['evidence_path' => $storedPath, 'evidence_mime' => $file->getMimeType(), 'evidence_hash' => $fileHash];
                            $details['evidence_recorded'] = true;
                        }
                        if ($data['classification'] !== 'conforming' && ! $line->evidence_path && $evidence === []) {
                            $this->fail('Añade evidencia privada del defecto o incidencia.');
                        }
                        $line->update([
                            'state' => $line->state === 'held' ? 'held' : 'inspected', 'classification' => $data['classification'],
                            'defect' => $message, 'observations' => $observations, 'inspected_by' => $actor->id, ...$evidence,
                        ]);
                        break;
                    case 'decide':
                        $this->decide($actor, $case, $line, $data, $key);
                        break;
                    case 'communicate':
                        $visibility = $data['visibility'];
                        abort_if($visibility === 'client' && $case->client_id === null, 409);
                        break;
                    case 'client_decision':
                        abort_unless($case->requires_client_decision && $case->client_id !== null, 409);
                        $visibility = 'client';
                        break;
                    case 'close':
                        abort_unless($case->arrived_at && $case->lines()->first(['id'])
                            && ! $case->lines()->whereIn('state', ['expected', 'pending', 'inspected'])->lockForUpdate()->first(['id']),
                            409, 'Registra la recepción y decide el destino de todas las líneas antes de cerrar.');
                        $case->update(['state' => 'closed', 'closed_at' => now()]);
                        break;
                    default:
                        $this->fail('Actuación desconocida.');
                }

                $case->events()->create([
                    'return_line_id' => $line?->id, 'user_id' => $actor->id, 'action' => $action,
                    'operation_key' => $key, 'fingerprint' => $hash, 'visibility' => $visibility, 'message' => $message,
                    'details' => $details + ['before' => $before, 'outcome' => $data['outcome'] ?? null,
                        'after' => $line?->only(['state', 'classification', 'expected_units', 'received_units', 'goods_receipt_id'])],
                ]);
            }, 5);
        } catch (Throwable $exception) {
            if (is_string($storedPath)) {
                Storage::disk('local')->delete($storedPath);
            }

            throw $exception;
        }
    }

    private function packaging(int $quantity, array $data): array
    {
        $capacity = isset($data['units_per_pallet']) ? (int) $data['units_per_pallet'] : null;
        $pallets = isset($data['pallet_count']) ? (int) $data['pallet_count'] : null;
        $raw = preg_split('/[\s,]+/', trim($data['peak_quantities'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        if ($raw === false || count($raw) > GoodsReceiptLine::MAX_PEAK_COLUMNS) {
            $this->fail('Indica hasta diez picos de la partida.');
        }

        $peaks = [];
        foreach ($raw as $peak) {
            if (! ctype_digit($peak) || (int) $peak < 1 || (int) $peak >= $capacity) {
                $this->fail('Cada pico debe ser una cantidad positiva inferior a la capacidad de un palé.');
            }
            $peaks[] = (int) $peak;
        }
        if (($pallets !== null || $peaks !== []) && ($capacity < 1 || (($pallets ?? 0) * $capacity) + array_sum($peaks) !== $quantity)) {
            $this->fail('Palés completos y picos deben sumar las unidades recibidas.');
        }

        return ['units_per_pallet' => $capacity, 'pallet_count' => $pallets, 'peaks' => $peaks];
    }

    private function split(ReturnCase $case, ?ReturnLine $line, int $expected, int $received, string $key, string $hash): array
    {
        abort_unless($line && in_array($line->state, ['expected', 'pending'], true), 409, 'Separa la línea antes de inspeccionarla.');
        $pending = $line->state === 'pending';
        if ($expected < 0 || $expected > $line->expected_units
            || ($pending && ($received < 1 || $received >= $line->received_units))
            || (! $pending && ($received !== 0 || $expected < 1 || $expected >= $line->expected_units))) {
            $this->fail('La separación debe conservar las cantidades esperadas y recibidas de las dos líneas.');
        }

        $split = $case->lines()->create([
            'description' => $line->description, 'inventory_movement_id' => $line->inventory_movement_id,
            'expected_units' => $expected, 'received_units' => $pending ? $received : null, 'state' => $line->state,
            'operation_key' => $key, 'creation_hash' => $hash,
        ]);
        $line->update([
            'expected_units' => $line->expected_units - $expected,
            'received_units' => $pending ? $line->received_units - $received : null,
        ]);

        return ['split_line_id' => $split->id, 'split_expected' => $expected, 'split_received' => $split->received_units];
    }

    private function decide(User $actor, ReturnCase $case, ?ReturnLine $line, array $data, string $key): void
    {
        abort_unless($line && in_array($line->state, ['inspected', 'held'], true), 409, 'Inspecciona la línea antes de decidir.');
        $decision = $data['outcome'];
        $reason = $data['reason'];
        if ($decision !== 'reject') {
            abort_unless($case->authorized_at !== null, 409, 'Autoriza la devolución antes de contabilizar.');
        }
        if ($decision === 'accept') {
            if ($line->classification !== 'conforming') {
                $this->fail('La reincorporación requiere clasificación conforme.');
            }
            if ($case->requires_client_decision && $case->events()->where('action', 'client_decision')
                ->reorder('id', 'desc')->lockForUpdate()->first()?->details['outcome'] !== 'approved') {
                $this->fail('Registra la autorización del cliente antes de reincorporar.');
            }
        }

        if ($line->state === 'held') {
            if ($decision === 'hold') {
                $this->fail('La mercancía ya está retenida.');
            }
            if ($decision === 'accept') {
                $this->stock->release($actor, $line, $reason, $key, isset($data['location_id']) ? (int) $data['location_id'] : null,
                    requireAvailableDestination: ! empty($data['require_available_destination']));
            } else {
                $this->stock->discard($actor, $line, $reason, $key);
            }
        } elseif ($decision !== 'reject') {
            $this->stock->post(
                $actor, $case, $line, (int) ($data['location_id'] ?? 0), $reason, $key, $decision === 'hold',
                requireAccreditedQuarantine: ($data['require_accredited_quarantine'] ?? false) === true,
            );
        }

        $line->update([
            'state' => ['accept' => 'accepted', 'hold' => 'held', 'reject' => 'rejected'][$decision],
            'decided_by' => $actor->id, 'decision_reason' => $reason,
        ]);
    }

    private function dispatch(?int $client, mixed $id): ?GoodsDispatch
    {
        if ($id === null) {
            return null;
        }

        $dispatch = GoodsDispatch::query()->where('client_id', $client)->whereNotNull('stock_applied_at')
            ->whereIn('status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED])->find($id);
        abort_unless($dispatch, 404, 'La expedición no pertenece al cliente o todavía no se ha contabilizado.');

        return $dispatch;
    }

    private function fingerprint(User $actor, string $action, array $data): string
    {
        return hash('sha256', json_encode([$actor->id, $action, $data], JSON_THROW_ON_ERROR));
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['return' => $message]);
    }
}
