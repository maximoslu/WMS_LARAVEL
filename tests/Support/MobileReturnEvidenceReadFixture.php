<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\OperationalTaskScope;
use App\Models\User;
use App\Services\Returns\ClientReturns;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class MobileReturnEvidenceReadFixture
{
    private readonly MobilePortalReturnLabFixture $portal;

    public function __construct(string $cohort)
    {
        $this->portal = new MobilePortalReturnLabFixture($cohort, pilot: false, intake: 'evidence_read');
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            $actors = $this->portal->seed();
            $cases = $this->portal->intakeCases();
            $admin = $this->actor('administracion');
            foreach ($cases as $side => $case) {
                MobileReturnEvidenceFixture::prepareDamagedReturn($case, $admin, $this->actor($side === 'own' ? 'almacen' : 'almacen2'));
            }
            $primary = $cases['own'];
            $other = $cases['other'];
            OperationalTaskScope::query()->where('client_id', $other->client_id)->where('warehouse_id', $other->warehouse_id)
                ->where('user_id', $admin->id)->sole()->update(['enabled' => false]);
            $line = $primary->lines()->sole();
            $baseline = $this->baseline();
            $this->audit($baseline);

            return [
                'returnId' => $primary->public_id, 'lineId' => (string) $line->id, 'reference' => $primary->external_reference,
                'dispatchReference' => $primary->dispatch->dispatchNumber(),
                'clientId' => (string) $primary->client_id, 'warehouseId' => (string) $primary->warehouse_id,
                'classification' => $line->classification, 'expectedUnits' => $line->expected_units, 'receivedUnits' => $line->received_units,
                'otherReturnId' => $other->public_id, 'otherLineId' => (string) $other->lines()->sole()->id, 'otherReference' => $other->external_reference,
                'otherClientId' => (string) $other->client_id, 'otherWarehouseId' => (string) $other->warehouse_id,
                'ownerLogin' => $actors['ownerLogin'], 'otherOwnerLogin' => $actors['otherLogin'],
                'fileSha256' => MobileReturnEvidenceFixture::SHA256, 'fileBytes' => MobileReturnEvidenceFixture::SIZE, 'baseline' => $baseline,
            ];
        }, 3);
    }

    /** @param array<string, string> $expected */
    public function audit(array $expected, bool $consumerStarted = false): array
    {
        $cases = $this->portal->intakeCases();
        $primary = $cases['own'];
        $other = $cases['other'];
        $admin = $this->actor('administracion');
        $clients = [$primary->client_id, $other->client_id];
        $actual = $this->baseline();
        $checks = [
            'base.campos' => count($expected) === count($actual),
            'lectura.sin_acuses' => ! DB::table('mobile_operation_receipts')->whereIn('client_id', $clients)->exists(),
            'inventario.sin_entradas' => ! DB::table('goods_receipts')->whereIn('client_id', $clients)->exists(),
            'inventario.solo_expediciones_iniciales' => InventoryMovement::query()->whereIn('client_id', $clients)->count() === 2
                && InventoryMovement::query()->whereIn('client_id', $clients)->where('movement_type', InventoryMovement::DISPATCH)->count() === 2,
            'inventario.sin_destino_cuarentena' => ! LocationCapacitySetting::query()->whereIn('location_id', Location::query()
                ->whereIn('warehouse_id', [$primary->warehouse_id, $other->warehouse_id])->select('id'))->exists(),
            'ajena.supervisor_fuera_de_ambito' => ! OperationalTaskScope::query()->where('user_id', $admin->id)
                ->where('client_id', $other->client_id)->where('warehouse_id', $other->warehouse_id)->where('enabled', true)->exists(),
        ];
        foreach ($actual as $key => $hash) {
            $checks[$key] = is_string($expected[$key] ?? null) && hash_equals($expected[$key], $hash);
        }
        foreach ($cases as $side => $case) {
            $line = $case->lines()->sole();
            $owner = User::query()->findOrFail($case->created_by);
            $detail = app(ClientReturns::class)->detail($owner, $case->public_id);
            $json = json_encode($detail, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $checks[$side.'.expediente'] = $case->state === 'inspection' && $case->authorized_at !== null && $case->arrived_at !== null
                && $case->closed_at === null && $line->state === 'inspected' && $line->classification === 'damaged'
                && $line->expected_units === 3 && $line->received_units === 2 && $line->goods_receipt_id === null;
            $checks[$side.'.eventos_sin_mutacion'] = $case->events()->reorder('id')->pluck('action')->all() === [
                'requested', 'authorize', 'arrive', 'receive', 'inspect',
            ];
            $checks[$side.'.portal_sin_metadatos_privados'] = $detail['state'] === 'inspection' && $detail['lines'][0]['state'] === 'inspected'
                && is_string($line->evidence_path) && ! str_contains($json, $line->evidence_path)
                && ! str_contains($json, MobileReturnEvidenceFixture::SHA256) && ! str_contains($json, 'application/pdf');
            foreach (MobileReturnEvidenceFixture::audit($line, true) as $name => $valid) {
                $checks[$side.'.'.$name] = $valid;
            }
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new MobileSupervisorReturnAuthorizationAuditException($failed, 'evidence_read');
        }

        return [
            'returnEvidenceReadConsumerStarted' => $consumerStarted, 'returnEvidenceReadFiles' => count($cases), 'returnEvidenceReadFileBytes' => MobileReturnEvidenceFixture::SIZE,
            'returnEvidenceReadNewEvents' => 0, 'returnEvidenceReadReceipts' => 0,
            'returnEvidenceReadNewStockMovements' => 0, 'returnEvidenceReadGoodsReceipts' => 0,
        ];
    }

    private function baseline(): array
    {
        $private = Storage::disk('local');
        $files = [...$private->files('return-inspections'), ...$private->files('receipt-quarantine')];
        sort($files, SORT_STRING);

        return $this->portal->intakeBaseline() + ['archivos_privados' => hash('sha256', json_encode($files, JSON_THROW_ON_ERROR))];
    }

    public function close(): array
    {
        $closed = $this->portal->close();

        return [
            'returnEvidenceReadClientsArchived' => $closed['retiredClients'], 'returnEvidenceReadAccountsRetired' => $closed['retiredAccounts'],
            'returnEvidenceReadSessionsRevoked' => $closed['revokedSessions'], 'returnEvidenceReadScopesRetired' => $closed['retiredScopes'],
        ];
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)->sole();
    }
}
