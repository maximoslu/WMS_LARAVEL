<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\MerchandiseManagementMode;
use App\Models\Booking;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\StockInventoryCountLine;
use App\Models\StockInventorySession;
use App\Models\StockPallet;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\Stock\BlindStockCount;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class MobileAgendaBlindFixture
{
    private readonly string $prefix;

    public function __construct(private readonly string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética inválida.');
        }
        $this->prefix = 'MOB-'.$cohort;
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            if ($this->bookings()->isNotEmpty() || Warehouse::query()->where('code', $this->prefix.'-INV')->exists()) {
                throw new RuntimeException('Conserva el resultado existente y usa una cohorte nueva.');
            }

            $admin = $this->actor('administracion');
            $first = $this->actor('almacen');
            $other = $this->actor('almacen2');
            $owner = $this->actor('aurora');
            $foreignOwner = $this->actor('brisa');
            $date = CarbonImmutable::today('Europe/Madrid')->toDateString();
            $booking = $this->createBooking($owner, 'N90101', 'A', $date);
            $foreignBooking = $this->createBooking($foreignOwner, 'N90102', 'B', $date);

            $warehouse = Warehouse::query()->create([
                'client_id' => $owner->client_id, 'code' => $this->prefix.'-INV',
                'name' => 'Nave de inventario '.$this->cohort, 'active' => true,
            ]);
            $location = Location::query()->create([
                'warehouse_id' => $warehouse->id, 'code' => $this->prefix.'-CIEGO',
                'name' => 'Ubicación sintética de recuento', 'zone' => $this->prefix, 'active' => true,
            ]);
            $item = Item::query()->create([
                'client_id' => $warehouse->client_id, 'sku' => $this->prefix.'-INV',
                'description' => 'Artículo sintético de recuento ciego', 'status' => Item::STATUS_ACTIVE, 'active' => true,
                'units_per_pallet' => 0, 'merchandise_management_mode' => MerchandiseManagementMode::Units,
                'default_location_id' => $location->id,
            ]);
            $this->receive($admin, $location, $item, $date);

            $recounter = User::query()->create([
                'name' => 'Segundo pase '.$this->cohort, 'email' => $this->recounterEmail(),
                'role_id' => $first->role_id, 'client_id' => $owner->client_id,
                'active' => true, 'password' => Str::password(48),
            ]);
            $scope = ['client_id' => $warehouse->client_id, 'warehouse_id' => $warehouse->id];
            foreach ([$first, $other] as $operator) {
                OperationalTaskScope::query()->create($scope + ['user_id' => $operator->id, 'enabled' => true]);
            }
            $counts = app(BlindStockCount::class);
            $countScope = $scope + ['zone' => $location->zone, 'recounter_id' => $recounter->id];
            $primary = $counts->start($admin, $countScope + ['counter_id' => $first->id]);
            $control = $counts->start($admin, $countScope + ['counter_id' => $other->id]);
            if ($primary === null || $control === null) {
                throw new RuntimeException('Faltan los recuentos ciegos sintéticos.');
            }

            return [
                'cohort' => $this->cohort,
                'bookingId' => (string) $booking->id, 'bookingReference' => $booking->referenceCode(),
                'bookingOtherId' => (string) $foreignBooking->id, 'bookingOtherReference' => $foreignBooking->referenceCode(),
                'bookingDate' => $date,
                'blindCountId' => (string) $primary->id, 'blindCountOtherId' => (string) $control->id,
                'blindCountSku' => $item->sku, 'blindCountLocation' => $location->code,
                'blindCountWarehouse' => $warehouse->name, 'blindCountLot' => $this->prefix.'-LOT',
                'blindCountLineId' => (string) $primary->countLines()->sole()->id,
                'blindCountOtherLineId' => (string) $control->countLines()->sole()->id,
                'portalDraftReference' => $this->portalDraftReference($owner),
            ];
        }, 3);
    }

    private function portalDraftReference(User $owner): ?string
    {
        $drafts = MerchandiseRequest::query()->where('client_id', $owner->client_id)->where('requested_by', $owner->id)
            ->where('notes', 'MOB-DRAFT-RL30DEC32A3-UI')->where('status', MerchandiseRequest::STATUS_DRAFT)->limit(2)->get();
        $draft = $drafts->count() === 1 ? $drafts->first() : null;

        if ($draft === null || $draft->shipped_at !== null || $draft->goodsDispatches()->exists()
            || StockReservation::query()->where('merchandise_request_id', $draft->id)->exists()
            || ! DB::table('mobile_portal_draft_receipts')->where('merchandise_request_id', $draft->id)
                ->where('client_id', $owner->client_id)->where('actor_id', $owner->id)->whereNotNull('completed_at')->exists()) {
            return null;
        }

        return $draft->referenceCode();
    }

    private function createBooking(User $owner, string $warehouseCode, string $suffix, string $date): Booking
    {
        $client = Client::query()->whereKey($owner->client_id)->where('active', true)
            ->whereIn('code', ['MOB-AURORA', 'MOB-BRISA'])->sole();
        $warehouse = Warehouse::query()->where('code', $warehouseCode)->where('client_id', $client->id)
            ->where('active', true)->sole();

        return self::createSyntheticBooking($owner, $warehouse, $this->prefix.'-BOOK-'.$suffix, $suffix, $date, Booking::STATUS_PLANNED);
    }

    public static function createSyntheticBooking(User $owner, ?Warehouse $warehouse, string $code, string $suffix, string $date, string $status): Booking
    {
        return Booking::query()->create([
            'client_id' => $owner->client_id, 'warehouse_id' => $warehouse?->id, 'requested_by' => $owner->id,
            'booking_code' => $code, 'type' => Booking::TYPE_ENTRY, 'status' => $status, 'scheduled_date' => $date,
            'scheduled_time_from' => '09:00:00', 'scheduled_time_to' => '09:30:00',
            'pallets_expected' => 2, 'loading_dock' => 'Muelle de ensayo '.$suffix,
        ]);
    }

    private function receive(User $admin, Location $location, Item $item, string $date): void
    {
        $receipt = GoodsReceipt::query()->create([
            'receipt_number' => $this->prefix.'-INV-ENT', 'client_id' => $item->client_id, 'created_by' => $admin->id,
            'status' => GoodsReceipt::STATUS_DRAFT, 'received_at' => $date, 'notify_on_confirmation' => false,
        ]);
        $receipt->lines()->create([
            'item_id' => $item->id, 'sku' => $item->sku, 'description' => $item->description,
            'location_id' => $location->id, 'lot' => $this->prefix.'-LOT', 'quantity_units' => 17, 'units_per_pallet' => 0,
        ]);
        app(GoodsReceiptConfirmationService::class)->confirm($receipt, $admin);
    }

    public function audit(bool $httpCapture = false, bool $browserCapture = false): array
    {
        return DB::transaction(function () use ($httpCapture, $browserCapture): array {
            $bookings = $this->bookings();
            if ($bookings->count() !== 2 || $bookings->contains(fn (Booking $booking): bool => $booking->status !== Booking::STATUS_PLANNED
                || $booking->google_calendar_event_id !== null || $booking->google_calendar_synced_at !== null
                || $booking->google_calendar_sync_error !== null)) {
                throw new RuntimeException('La agenda sintética cambió o alcanzó un calendario externo.');
            }

            $warehouse = $this->warehouse();
            $recounter = User::query()->where('email', $this->recounterEmail())->where('active', true)->sole();
            $operator = $this->actor('almacen');
            $other = $this->actor('almacen2');
            $expected = [$operator->id, $other->id];
            $expectedCapture = [$operator->id => $browserCapture, $other->id => $httpCapture];
            $counts = StockInventorySession::query()->where('client_id', $warehouse->client_id)
                ->where('scope_filters->warehouse_id', $warehouse->id)->where('scope_filters->zone', $this->prefix)
                ->orderBy('counter_id')->get();
            sort($expected);
            if ($counts->pluck('counter_id')->map(fn ($id): int => (int) $id)->all() !== $expected) {
                throw new RuntimeException('Cambió el conjunto de operadores asignados.');
            }

            $batchIds = [];
            foreach ($counts as $count) {
                $line = $count->countLines()->sole();
                $batchIds[] = (int) $line->stock_pallet_id;
                $audit = DB::table('audit_logs')->where('auditable_type', $count->getMorphClass())->where('auditable_id', $count->id)
                    ->where('module', 'stock_inventory')->orderBy('id')->pluck('event')->all();
                if ($count->mode !== StockInventorySession::MODE_BLIND || (int) $count->recounter_id !== (int) $recounter->id
                    || (int) $line->version !== 1 || (int) $line->expected_units !== 17
                    || $line->decided_by !== null || $line->movement_id !== null) {
                    throw new RuntimeException('Hubo una decisión o movimiento de recuento inesperado.');
                }
                if ($expectedCapture[$count->counter_id]) {
                    $this->auditCapture($count, $line, $audit);
                } elseif ($count->status !== StockInventorySession::STATUS_IN_PROGRESS || $count->final_summary !== null
                    || $line->state !== 'first' || $line->readings()->exists() || $audit !== ['stock_count_started']) {
                    throw new RuntimeException('Hubo una escritura de recuento, decisión o movimiento inesperado.');
                }
            }

            $readings = (int) $httpCapture + (int) $browserCapture;
            if ($readings > 0 && DB::table('mobile_blind_reading_receipts')->whereIn('count_id', $counts->modelKeys())->count() !== $readings) {
                throw new RuntimeException('El total de recibos no concilia con las lecturas autorizadas.');
            }
            if (count(array_unique($batchIds)) !== 1) {
                throw new RuntimeException('Los recuentos no comparten la partida de control.');
            }
            $batch = StockPallet::query()->where('client_id', $warehouse->client_id)->findOrFail($batchIds[0]);
            $movement = InventoryMovement::query()->where('stock_pallet_id', $batch->id)->sole();
            if ((int) $batch->quantity_units !== 17 || $movement->movement_type !== InventoryMovement::RECEIPT
                || (int) $movement->units_delta !== 17 || (int) $movement->location_id !== (int) $batch->location_id) {
                throw new RuntimeException('El stock de control no concilia con la recepción de 17 unidades.');
            }

            return [
                'cohort' => $this->cohort, 'bookings' => 2, 'calendarSyncs' => 0, 'blindCounts' => 2,
                'countLines' => 2, 'countReadings' => $readings,
                'countDecisions' => 0, 'inventoryMovementsAfterSeed' => 0,
                'units' => 17,
            ] + ($readings > 0 ? ['countReceipts' => $readings] : []);
        });
    }

    private function auditCapture(StockInventorySession $count, StockInventoryCountLine $line, array $audit): void
    {
        $reading = $line->readings()->sole();
        $receipt = DB::table('mobile_blind_reading_receipts')->where('count_id', $count->id)->sole();
        $finished = (int) $reading->physical_units === (int) $line->expected_units;
        $expectedAudit = $finished ? ['stock_count_started', 'stock_count_completed'] : ['stock_count_started'];
        $expectedStatus = $finished ? StockInventorySession::STATUS_COMPLETED : StockInventorySession::STATUS_IN_PROGRESS;
        if ((int) $reading->round !== 1 || (int) $reading->version !== 1 || (int) $reading->user_id !== (int) $count->counter_id
            || $line->state !== ($finished ? 'matched' : 'second') || $count->status !== $expectedStatus || $audit !== $expectedAudit
            || (int) $receipt->actor_id !== (int) $reading->user_id || (int) $receipt->client_id !== (int) $count->client_id
            || (int) $receipt->warehouse_id !== (int) $count->scope_filters['warehouse_id'] || (int) $receipt->line_id !== (int) $line->id
            || (int) $receipt->reading_id !== (int) $reading->id || (int) $receipt->round !== 1 || (int) $receipt->version !== 1
            || $receipt->state !== 'recorded' || $receipt->completed_at === null) {
            throw new RuntimeException('La lectura de laboratorio no concilia con su recibo y la ronda asignada.');
        }
    }

    public function close(): array
    {
        $warehouse = $this->warehouse();
        $operatorIds = [$this->actor('almacen')->id, $this->actor('almacen2')->id];
        $scopes = OperationalTaskScope::query()->where('client_id', $warehouse->client_id)
            ->where('warehouse_id', $warehouse->id)->whereIn('user_id', $operatorIds)->where('enabled', true)
            ->update(['enabled' => false]);
        $recounter = User::query()->where('email', $this->recounterEmail())->where('active', true)
            ->update(['active' => false]);
        $bookings = $this->bookings();
        $admin = $this->actor('administracion');
        foreach ($bookings as $booking) {
            $booking->update([
                'status' => Booking::STATUS_CANCELLED, 'cancelled_by' => $admin->id, 'cancelled_at' => now(),
            ]);
        }
        if ($scopes !== 2 || $recounter !== 1 || $bookings->count() !== 2) {
            throw new RuntimeException('El cierre sintético requiere cotejar los registros pendientes.');
        }

        return ['cohort' => $this->cohort, 'scopesRetired' => $scopes, 'bookingsCancelled' => 2, 'recounterDisabled' => true];
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)->sole();
    }

    private function bookings(): Collection
    {
        return Booking::query()->whereIn('booking_code', [$this->prefix.'-BOOK-A', $this->prefix.'-BOOK-B'])->get();
    }

    private function warehouse(): Warehouse
    {
        return Warehouse::query()->where('code', $this->prefix.'-INV')->whereHas('client', fn ($query) => $query->where('code', 'MOB-AURORA'))->sole();
    }

    private function recounterEmail(): string
    {
        return 'recounter-'.strtolower($this->cohort).'@mobile-lab.test';
    }
}
