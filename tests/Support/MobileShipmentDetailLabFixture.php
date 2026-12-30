<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\Item;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class MobileShipmentDetailLabFixture
{
    private const LOADED_UNITS = 16;

    private readonly string $prefix;

    public function __construct(string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.'-EXP';
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            if (GoodsDispatch::query()->whereIn('dispatch_number', $this->references())->exists()
                || Item::query()->whereIn('sku', $this->skus())->exists()) {
                throw new RuntimeException('Usa una cohorte nueva para el detalle de expedición.');
            }
            $administrator = User::query()->where('email', 'administracion@mobile-lab.test')->where('active', true)->sole();
            $sentAt = now();
            $shipments = [];

            foreach (['A' => 'MOB-AURORA', 'B' => 'MOB-BRISA'] as $side => $clientCode) {
                $client = Client::query()->where('code', $clientCode)->where('active', true)->sole();
                $shipment = GoodsDispatch::query()->create([
                    'dispatch_number' => $this->prefix.'-'.$side, 'client_id' => $client->id,
                    'type' => GoodsDispatch::TYPE_MANUAL, 'status' => GoodsDispatch::STATUS_SENT, 'sent_at' => $sentAt,
                    'created_by' => $administrator->id, 'notes' => $this->prefix, 'camion_propio' => true,
                ]);

                foreach ($side === 'A' ? ['A', 'PLAN'] : ['B'] as $label) {
                    $item = Item::query()->create([
                        'client_id' => $client->id, 'sku' => $this->prefix.'-'.$label,
                        'description' => 'Artículo sintético de expedición '.$label, 'units_per_pallet' => 12,
                        'active' => true, 'status' => Item::STATUS_ACTIVE,
                    ]);
                    $loaded = $label === 'A';
                    $shipment->lines()->create([
                        'item_id' => $item->id, 'sku' => $item->sku, 'description' => $item->description,
                        'lot' => $this->prefix.'-LOT-'.$label, 'line_type' => 'pallet', 'units_per_pallet' => 12,
                        'pallets' => 1, 'requested_pallets' => 1, 'requested_units' => $loaded ? self::LOADED_UNITS : 12,
                        'loaded_pallets' => $loaded ? 1 : null, 'loaded_partial_units' => $loaded ? 4 : null,
                        'confirmed_by' => $loaded ? $administrator->id : null, 'confirmed_at' => $loaded ? $sentAt : null,
                    ]);
                }
                $shipments[$side] = $shipment;
            }

            return [
                'shipmentId' => 'expedicion-'.$shipments['A']->id, 'shipmentReference' => $shipments['A']->dispatchNumber(),
                'shipmentOtherId' => 'expedicion-'.$shipments['B']->id, 'shipmentOtherReference' => $shipments['B']->dispatchNumber(),
                'shipmentSku' => $this->prefix.'-A', 'shipmentUnits' => self::LOADED_UNITS,
                'shipmentAuditSha256' => $this->digest($this->snapshot()),
            ];
        }, 3);
    }

    public function audit(string $expected): array
    {
        $snapshot = $this->snapshot();
        if (preg_match('/\A[0-9a-f]{64}\z/', $expected) !== 1
            || ! hash_equals($expected, $this->digest($snapshot)) || $this->hasFulfillmentEffects($snapshot)) {
            throw new RuntimeException('Cambió la expedición sintética después de preparar el fixture.');
        }

        return ['shipmentRows' => 2, 'shipmentLoadedUnits' => self::LOADED_UNITS, 'shipmentStockWrites' => 0, 'shipmentEvidenceWrites' => 0];
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $shipments = $this->shipments()->orderBy('id')->lockForUpdate()->get();
            $retirable = [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_CANCELLED];
            if ($shipments->count() !== 2
                || $shipments->contains(fn (GoodsDispatch $shipment): bool => ! in_array($shipment->status, $retirable, true))
                || $this->hasFulfillmentEffects($this->snapshot())) {
                throw new RuntimeException('La salida sintética requiere conciliación antes de retirarla de la lista.');
            }

            $retired = $this->shipments()->whereKey($shipments->modelKeys())->where('status', GoodsDispatch::STATUS_SENT)
                ->update(['status' => GoodsDispatch::STATUS_CANCELLED]);

            return ['shipmentRowsRetired' => $retired];
        }, 3);
    }

    private function hasFulfillmentEffects(array $snapshot): bool
    {
        return $snapshot['stock']->isNotEmpty() || $snapshot['movements']->isNotEmpty()
            || $snapshot['allocations']->isNotEmpty() || $snapshot['manifests']->isNotEmpty() || $snapshot['packing']->isNotEmpty()
            || $snapshot['shipments']->contains(fn (GoodsDispatch $shipment): bool => $shipment->hasStockApplied()
                || $shipment->hasWarehouseStockApplied() || $shipment->deca_document_id !== null
                || $shipment->delivery_note_sent_at !== null);
    }

    private function snapshot(): array
    {
        $shipments = $this->shipments()->orderBy('id')->get();
        $ids = $shipments->modelKeys();
        $items = DB::table('items')->whereIn('sku', $this->skus())->orderBy('id')->get();
        $lines = DB::table('goods_dispatch_lines')->whereIn('goods_dispatch_id', $ids)->orderBy('id')->get();
        $type = (new GoodsDispatch)->getMorphClass();

        return [
            'shipments' => $shipments, 'lines' => $lines, 'items' => $items,
            'allocations' => DB::table('goods_dispatch_line_allocations')->whereIn('goods_dispatch_line_id', $lines->pluck('id'))->orderBy('id')->get(),
            'stock' => DB::table('stock_pallets')->whereIn('item_id', $items->pluck('id'))->orderBy('id')->get(),
            'movements' => DB::table('inventory_movements')->whereIn('item_id', $items->pluck('id'))
                ->orWhere(fn ($query) => $query->where('source_type', $type)->whereIn('source_id', $ids))->orderBy('id')->get(),
            'manifests' => DB::table('dispatch_manifest_shipments')->whereIn('goods_dispatch_id', $ids)->orderBy('id')->get(),
            'packing' => DB::table('packing_jobs')->whereIn('goods_dispatch_id', $ids)->orderBy('id')->get(),
            'audit' => DB::table('audit_logs')->where('auditable_type', $type)->whereIn('auditable_id', $ids)->orderBy('id')->get(),
        ];
    }

    private function digest(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    }

    private function shipments(): Builder
    {
        return GoodsDispatch::query()->where('notes', $this->prefix)
            ->where(function (Builder $query): void {
                $query->where(fn (Builder $own) => $own->where('dispatch_number', $this->prefix.'-A')
                    ->whereHas('client', fn (Builder $client) => $client->where('code', 'MOB-AURORA')))
                    ->orWhere(fn (Builder $other) => $other->where('dispatch_number', $this->prefix.'-B')
                        ->whereHas('client', fn (Builder $client) => $client->where('code', 'MOB-BRISA')));
            });
    }

    private function references(): array
    {
        return [$this->prefix.'-A', $this->prefix.'-B'];
    }

    private function skus(): array
    {
        return [...$this->references(), $this->prefix.'-PLAN'];
    }
}
