<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\MerchandiseManagementMode;
use App\Jobs\ProcessMerchandiseRequestSubmittedNotificationsJob;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\MerchandiseRequests\MerchandiseRequestCreationService;
use App\Services\Mobile\MobileAccess;
use App\Support\Stock\StockLinePayloadResolver;
use App\Support\WmsLineType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class MobilePortalDraftLabFixture
{
    private readonly string $prefix;

    private readonly string $resultPrefix;

    private readonly string $label;

    public function __construct(string $cohort, private readonly string $operation = 'edit')
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1 || ! in_array($operation, ['edit', 'submit'], true)) {
            throw new RuntimeException('Cohorte u operación sintética inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.'-'.strtoupper($operation);
        $this->resultPrefix = 'draft'.ucfirst($operation);
        $this->label = $operation === 'submit' ? 'envío' : 'edición';
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            if (MerchandiseRequest::query()->whereIn('portal_reference', $this->references())->exists()
                || Item::query()->whereIn('sku', $this->references())->exists()) {
                throw new RuntimeException('Usa una cohorte nueva para el ensayo de '.$this->label.'.');
            }

            $administrator = User::query()->where('email', 'administracion@mobile-lab.test')->where('active', true)->sole();
            $orders = [];
            foreach (['A' => 'aurora', 'B' => 'brisa'] as $side => $account) {
                $owner = $this->owner($account);
                $reference = $this->prefix.'-'.$side;
                $item = $this->receiveStock($administrator, $owner, $reference);
                $resolved = app(StockLinePayloadResolver::class)->resolve($owner->client_id, [[
                    'item_id' => $item->id, 'line_type' => WmsLineType::UNIT, 'quantity' => 5,
                ]], activeOnly: true, requireAvailableStock: true, forOrder: true);
                if ($resolved['errors'] !== [] || count($resolved['lines']) !== 1) {
                    throw new RuntimeException('No se pudo preparar la línea sintética de '.$this->label.'.');
                }

                $orders[$side] = app(MerchandiseRequestCreationService::class)->create(
                    $owner->client_id, $owner,
                    [
                        'portal_reference' => $reference, 'notes' => $this->initialNote($side), 'service_level' => 'standard_24h',
                        ...($this->operation === 'submit' ? ['requested_delivery_date' => today()->addDays(5)->toDateString()] : []),
                    ],
                    $resolved['lines'], draft: true, auditSource: 'mobile_lab_fixture',
                );
            }

            return [
                $this->resultPrefix.'Id' => (string) $orders['A']->id,
                $this->resultPrefix.'Reference' => $orders['A']->referenceCode(),
                $this->resultPrefix.'OtherId' => (string) $orders['B']->id,
                $this->resultPrefix.'OtherReference' => $orders['B']->referenceCode(),
                $this->resultPrefix.'Sku' => $this->prefix.'-A',
                $this->resultPrefix.'Note' => $this->expectedNote(),
                $this->resultPrefix.'AuditSha256' => $this->snapshot($this->orders()),
            ];
        }, 3);
    }

    public function audit(string $expected): array
    {
        $orders = $this->orders();
        $visible = $orders->get($this->prefix.'-A');
        $control = $orders->get($this->prefix.'-B');
        $submitting = $this->operation === 'submit';
        $expectedStatus = $submitting ? MerchandiseRequest::STATUS_PENDING : MerchandiseRequest::STATUS_DRAFT;
        if ($visible->status !== $expectedStatus || ! $control->isDraft()
            || preg_match('/\A[0-9a-f]{64}\z/', $expected) !== 1 || ! hash_equals($expected, $this->snapshot($orders))
            || $visible->notes !== $this->expectedNote()) {
            throw new RuntimeException('El resultado del borrador sintético no coincide con el ensayo de '.$this->label.'.');
        }

        $ids = $orders->modelKeys();
        $event = $submitting ? 'merchandise_request_draft_submitted' : 'merchandise_request_draft_saved';
        $history = DB::table('audit_logs')->where('auditable_type', $visible->getMorphClass())->whereIn('auditable_id', $ids)
            ->where('event', $event)->where('source', '<>', 'mobile_lab_fixture')->get();
        $receipts = DB::table('mobile_portal_draft_'.$this->operation.'_receipts')->whereIn('merchandise_request_id', $ids)->get();
        $record = $receipts->first();
        $entry = $history->first();
        if ($history->count() !== 1 || $receipts->count() !== 1
            || (int) $record->merchandise_request_id !== $visible->id || (int) $record->actor_id !== $visible->requested_by
            || (int) $record->client_id !== $visible->client_id || $record->completed_at === null
            || ! is_string($record->version) || preg_match('/\A[0-9a-f]{64}\z/', $record->version) !== 1
            || (int) $entry->auditable_id !== $visible->id || (int) $entry->user_id !== $visible->requested_by
            || (int) $entry->client_id !== $visible->client_id || $entry->source !== 'mobile_lab'
            || $entry->correlation_id !== $record->correlation_id) {
            throw new RuntimeException('La cohorte debe conservar un único acto auditado de '.$this->label.' y su comprobante.');
        }
        if ($submitting && ($record->order_reference !== $visible->referenceCode() || $record->completed_at !== $entry->occurred_at
            || CarbonImmutable::parse($record->completed_at, config('app.timezone'))->toDateString() !== $visible->requested_date?->toDateString())) {
            throw new RuntimeException('El pedido sintético no coincide con la referencia o la fecha del comprobante de envío.');
        }

        $this->assertNoEffects($orders, $ids);

        return [
            ($submitting ? 'draftSubmissions' : 'draftEdits') => 1,
            $this->resultPrefix.'Receipts' => 1,
            $this->resultPrefix.'Reservations' => 0,
            $this->resultPrefix.'Shipments' => 0,
            $this->resultPrefix.'Notices' => 0,
        ];
    }

    /** @param Collection<string, MerchandiseRequest> $orders
     * @param  list<int>  $orderIds
     */
    private function assertNoEffects(Collection $orders, array $orderIds): void
    {
        $references = $orders->flatMap(function (MerchandiseRequest $order): array {
            $draft = clone $order;
            $draft->status = MerchandiseRequest::STATUS_DRAFT;

            return [$order->referenceCode(), $draft->referenceCode()];
        })->unique()->values();
        $hasEffects = DB::table('stock_reservations')->whereIn('merchandise_request_id', $orderIds)->exists()
            || DB::table('goods_dispatches')->whereIn('merchandise_request_id', $orderIds)->exists()
            || DB::table('notifications')->whereIn('data->reference', $references)->exists()
            || DB::table('notification_deliveries')->where('source_type', 'merchandise_request')->whereIn('source_id', $orderIds)->exists()
            || $this->hasSubmissionJobs($orderIds);
        if ($hasEffects) {
            throw new RuntimeException('Se detectaron reservas, expediciones o avisos vinculados al borrador sintético.');
        }
    }

    /** @param list<int> $orderIds */
    private function hasSubmissionJobs(array $orderIds): bool
    {
        $targets = array_map(fn (int $id): string => serialize('merchandiseRequestId').serialize($id), $orderIds);

        return DB::table('jobs')->where('payload->displayName', ProcessMerchandiseRequestSubmittedNotificationsJob::class)
            ->pluck('payload')->contains(function (string $payload) use ($targets): bool {
                $command = json_decode($payload, true, flags: JSON_THROW_ON_ERROR)['data']['command'] ?? '';
                foreach ($targets as $target) {
                    if (str_contains($command, $target)) {
                        return true;
                    }
                }

                return false;
            });
    }

    private function receiveStock(User $administrator, User $owner, string $reference): Item
    {
        $warehouse = Warehouse::query()->create([
            'client_id' => $owner->client_id, 'code' => $reference, 'name' => 'Nave de '.$this->label.' '.$reference, 'active' => true,
        ]);
        $location = Location::query()->create([
            'warehouse_id' => $warehouse->id, 'code' => $reference.'-Z', 'name' => 'Ubicación sintética de '.$this->label,
            'active' => true,
        ]);
        $item = Item::query()->create([
            'client_id' => $owner->client_id, 'sku' => $reference, 'description' => 'Artículo sintético de '.$this->label,
            'units_per_pallet' => 0, 'merchandise_management_mode' => MerchandiseManagementMode::Units,
            'active' => true, 'status' => Item::STATUS_ACTIVE, 'default_location_id' => $location->id,
        ]);
        $receipt = GoodsReceipt::query()->create([
            'receipt_number' => $reference.'-ENT', 'client_id' => $owner->client_id, 'created_by' => $administrator->id,
            'status' => GoodsReceipt::STATUS_DRAFT, 'received_at' => today()->toDateString(), 'notify_on_confirmation' => false,
        ]);
        $receipt->lines()->create([
            'item_id' => $item->id, 'sku' => $item->sku, 'description' => $item->description, 'location_id' => $location->id,
            'lot' => $reference, 'quantity_units' => 20, 'units_per_pallet' => 0,
        ]);
        app(GoodsReceiptConfirmationService::class)->confirm($receipt, $administrator);

        return $item;
    }

    /** @param Collection<string, MerchandiseRequest> $orders */
    private function snapshot(Collection $orders): string
    {
        $items = DB::table('items')->whereIn('sku', $this->references())->orderBy('id')->get();
        $lines = DB::table('merchandise_request_lines')->where(fn ($query) => $query
            ->whereIn('merchandise_request_id', $orders->modelKeys())->orWhereIn('item_id', $items->pluck('id')))
            ->orderBy('merchandise_request_id')->orderBy('id')->get();
        $mutable = $this->operation === 'submit' ? ['status', 'requested_date', 'updated_at'] : ['notes', 'updated_at'];

        return hash('sha256', json_encode([
            'orders' => $orders->map(fn (MerchandiseRequest $order, string $reference): array => Arr::except(
                $order->getAttributes(), $reference === $this->prefix.'-A' ? $mutable : [],
            )),
            'lines' => $lines->map(fn (object $line): array => Arr::except((array) $line, ['id', 'created_at', 'updated_at'])),
            'items' => $items,
            'stock' => DB::table('stock_pallets')->whereIn('item_id', $items->pluck('id'))->orderBy('id')->get(),
            'movements' => DB::table('inventory_movements')->whereIn('item_id', $items->pluck('id'))->orderBy('id')->get(),
        ], JSON_THROW_ON_ERROR));
    }

    /** @return Collection<string, MerchandiseRequest> */
    private function orders(): Collection
    {
        $orders = MerchandiseRequest::query()->whereIn('portal_reference', $this->references())
            ->orderBy('portal_reference')->get()->keyBy('portal_reference');
        foreach (['A' => 'aurora', 'B' => 'brisa'] as $side => $account) {
            $order = $orders->get($this->prefix.'-'.$side);
            $owner = $this->owner($account);
            if ($order === null || $order->requested_by !== $owner->id || $order->client_id !== $owner->client_id) {
                throw new RuntimeException('El borrador sintético ya no pertenece al titular.');
            }
        }

        return $orders;
    }

    private function owner(string $account): User
    {
        $owner = User::query()->where('email', $account.'@mobile-lab.test')
            ->whereHas('client', fn ($query) => $query->where('code', 'MOB-'.strtoupper($account)))->sole();
        if (! app(MobileAccess::class)->portalOwner($owner)) {
            throw new RuntimeException('Falta el titular del cliente sintético de '.$this->label.'.');
        }

        return $owner;
    }

    private function references(): array
    {
        return [$this->prefix.'-A', $this->prefix.'-B'];
    }

    private function initialNote(string $side): string
    {
        return 'Borrador de '.$this->label.' '.$this->prefix.'-'.$side;
    }

    private function expectedNote(): string
    {
        return $this->operation === 'submit' ? $this->initialNote('A') : 'Nota editada en Mobile '.$this->prefix;
    }
}
