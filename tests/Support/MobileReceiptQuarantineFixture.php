<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\MerchandiseManagementMode;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\InboundNotice;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\OperationalTaskScope;
use App\Models\ReceiptQuarantineCase;
use App\Models\StockPallet;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceipts\GoodsReceiptConfirmationService;
use App\Services\GoodsReceipts\InboundNotices;
use App\Services\GoodsReceipts\ReceiptQuarantine;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class MobileReceiptQuarantineFixture
{
    private const PENDING_UNITS = 4;

    private const HELD_UNITS = 6;

    private const OTHER_UNITS = 3;

    private readonly string $prefix;

    public function __construct(string $cohort, private readonly bool $release = false)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética de retenciones inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.($release ? '-QUAR-RELEASE' : '-QUAR');
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            if ($this->clients()->isNotEmpty()) {
                throw new RuntimeException('Usa una cohorte nueva para el ensayo de retenciones.');
            }
            $admin = $this->actor('administracion');
            $operator = $this->actor('almacen');
            $control = $this->actor('almacen2');
            $first = $this->pair($this->prefix, $admin, $operator, self::PENDING_UNITS + self::HELD_UNITS);
            $second = $this->pair($this->prefix.'-CONTROL', $admin, $control, self::OTHER_UNITS);
            $pending = $this->record($first, $admin, $operator, 'PENDING', self::PENDING_UNITS);
            $held = $this->record($first, $admin, $operator, 'HELD', self::HELD_UNITS);
            $other = $this->record($second, $admin, $control, 'OTHER', self::OTHER_UNITS);
            app(GoodsReceiptConfirmationService::class)->confirm($held, $operator);

            return [
                'quarantineClientId' => (string) $first['notice']->client_id, 'quarantineWarehouseId' => (string) $first['notice']->warehouse_id,
                'quarantinePendingReference' => $pending->receipt_number, 'quarantineHeldReference' => $held->receipt_number,
                'quarantinePendingUnits' => self::PENDING_UNITS, 'quarantineHeldUnits' => self::HELD_UNITS,
                'quarantineOtherClientId' => (string) $second['notice']->client_id,
                'quarantineOtherWarehouseId' => (string) $second['notice']->warehouse_id,
                'quarantineOtherReference' => $other->receipt_number, 'quarantineAuditSha256' => $this->snapshot(),
            ];
        }, 3);
    }

    public function seedRelease(): void
    {
        DB::transaction(function (): void {
            if (! $this->release || $this->clients()->isNotEmpty()) {
                throw new RuntimeException('Usa una cohorte nueva para el ensayo de liberación de retención.');
            }
            $admin = $this->actor('administracion');
            $operator = $this->actor('almacen');
            $control = $this->actor('almacen2');
            $first = $this->pair($this->prefix, $admin, $operator, self::HELD_UNITS + 2);
            $second = $this->pair($this->prefix.'-CONTROL', $admin, $control, self::OTHER_UNITS);
            $protected = Location::query()->create([
                'warehouse_id' => $first['notice']->warehouse_id, 'code' => $this->prefix.'-Q',
                'name' => 'Cuarentena sintética acreditada', 'active' => true,
            ]);
            LocationCapacitySetting::query()->create([
                'location_id' => $protected->id, 'version' => 1,
                'facts' => ['use' => ['status' => 'accredited', 'value' => 'quarantine']],
            ]);
            $confirmation = app(GoodsReceiptConfirmationService::class);
            $confirmation->confirm($this->record($first, $admin, $operator, 'HELD', self::HELD_UNITS), $operator);
            $confirmation->confirm($this->record($second, $admin, $control, 'OTHER', self::OTHER_UNITS), $control);
            $confirmation->confirm($this->record(array_replace($first, ['location' => $protected]), $admin, $operator, 'PROTECTED', 2), $operator);

            OperationalTaskScope::query()->where('client_id', $second['notice']->client_id)->where('warehouse_id', $second['notice']->warehouse_id)
                ->where('user_id', $admin->id)->sole()->update(['enabled' => false]);
        }, 3);
    }

    /** @return array<string, ReceiptQuarantineCase> */
    public function releaseCases(): array
    {
        $clients = $this->clients();

        return array_map(fn (string $suffix): ReceiptQuarantineCase => ReceiptQuarantineCase::query()
            ->whereHas('receipt', fn ($query) => $query->whereIn('client_id', $clients)->where('receipt_number', $this->prefix.'-'.$suffix))
            ->with(['receipt', 'receiptLine'])->sole(), ['primary' => 'HELD', 'control' => 'OTHER', 'protected' => 'PROTECTED']);
    }

    public function audit(string $expected): array
    {
        if (! hash_equals($expected, $this->snapshot())) {
            throw new RuntimeException('La consulta modificó retenciones, evidencias, autorizaciones o inventario sintéticos.');
        }

        return [
            'quarantineReadPendingCases' => 2, 'quarantineReadHeldCases' => 1,
            'quarantineReadTrackedUnits' => self::PENDING_UNITS + self::HELD_UNITS + self::OTHER_UNITS,
            'quarantineReadWrites' => 0,
        ];
    }

    public function close(): array
    {
        $closed = DB::transaction(function (): array {
            $clients = $this->clients();
            $retired = OperationalTaskScope::query()->whereIn('client_id', $clients)->where('enabled', true)->update(['enabled' => false]);
            $archived = Client::query()->whereKey($clients)->where('active', true)->update(['active' => false]);

            return ['quarantineReadScopesRetired' => $retired, 'quarantineReadClientsArchived' => $archived];
        }, 3);
        if ($closed['quarantineReadScopesRetired'] !== ($this->release ? 3 : 4) || $closed['quarantineReadClientsArchived'] !== 2) {
            throw new RuntimeException('Se aisló la cohorte localizada. Su perímetro de retenciones requiere revisar los ámbitos.');
        }

        return $closed;
    }

    private function pair(string $code, User $admin, User $operator, int $units): array
    {
        $client = new Client;
        $client->forceFill([
            'name' => 'Cliente sintético de retención '.$code, 'code' => $code, 'active' => true,
            'stock_reservations_enabled_at' => now(),
        ])->save();
        $warehouse = Warehouse::query()->create([
            'client_id' => $client->id, 'name' => 'Nave de retención '.$code, 'code' => $code, 'active' => true,
        ]);
        $location = Location::query()->create([
            'warehouse_id' => $warehouse->id, 'code' => $code.'-A', 'name' => 'Recepción sintética', 'active' => true,
        ]);
        foreach ([$admin, $operator] as $actor) {
            OperationalTaskScope::query()->create([
                'user_id' => $actor->id, 'client_id' => $client->id, 'warehouse_id' => $warehouse->id, 'enabled' => true,
            ]);
        }
        $item = Item::query()->create([
            'client_id' => $client->id, 'sku' => $code, 'description' => 'Artículo sintético de retención',
            'units_per_pallet' => 0, 'merchandise_management_mode' => MerchandiseManagementMode::Units,
            'active' => true, 'status' => Item::STATUS_ACTIVE, 'default_location_id' => $location->id,
        ]);
        $notice = app(InboundNotices::class)->create($admin, [
            'client_id' => $client->id, 'warehouse_id' => $warehouse->id,
            'lines' => [['item_id' => $item->id, 'expected_units' => $units]],
        ]);

        return compact('notice', 'location', 'item');
    }

    private function record(array $pair, User $admin, User $actor, string $suffix, int $units): GoodsReceipt
    {
        /** @var InboundNotice $notice */
        $notice = $pair['notice'];
        $number = $this->prefix.'-'.$suffix;
        $receipt = GoodsReceipt::query()->create([
            'receipt_number' => $number, 'client_id' => $notice->client_id,
            'created_by' => $actor->id, 'status' => GoodsReceipt::STATUS_DRAFT,
            'received_at' => today()->toDateString(), 'notify_on_confirmation' => false,
        ]);
        $line = $receipt->lines()->create([
            'item_id' => $pair['item']->id, 'sku' => $pair['item']->sku, 'description' => $pair['item']->description,
            'location_id' => $pair['location']->id, 'lot' => $number, 'quantity_units' => $units, 'units_per_pallet' => 0,
        ]);
        $receipt = app(InboundNotices::class)->link($admin, $notice, $receipt);
        app(ReceiptQuarantine::class)->record(
            $actor, $receipt, $line, $units, 'Daño documentado en el ensayo sintético.',
            UploadedFile::fake()->createWithContent('prueba.pdf', "%PDF-1.4\n% Evidencia sintética del recinto\n"),
            (string) Str::uuid(),
        );

        return $receipt;
    }

    private function snapshot(): string
    {
        $clients = $this->clients();
        $rows = ['clients' => DB::table('clients')->whereIn('id', $clients)->orderBy('id')->get()];
        foreach ([
            'warehouses', 'operational_task_scopes', 'goods_receipts', 'inbound_notices',
            'stock_pallets', 'stock_reservations', 'inventory_movements', 'audit_logs',
        ] as $table) {
            $rows[$table] = DB::table($table)->whereIn('client_id', $clients)->orderBy('id')->get();
        }
        foreach ($rows['goods_receipts'] as $receipt) {
            $notice = $rows['inbound_notices']->firstWhere('id', $receipt->inbound_notice_id);
            if ($notice === null || (int) $notice->client_id !== (int) $receipt->client_id) {
                throw new RuntimeException('Cada retención sintética requiere su aviso en el cliente de origen.');
            }
        }
        $receiptIds = $rows['goods_receipts']->pluck('id');
        $rows['goods_receipt_lines'] = DB::table('goods_receipt_lines')->whereIn('goods_receipt_id', $receiptIds)->orderBy('id')->get();
        $rows['inbound_notice_lines'] = DB::table('inbound_notice_lines')
            ->whereIn('inbound_notice_id', $rows['inbound_notices']->pluck('id'))->orderBy('id')->get();
        $cases = DB::table('receipt_quarantine_cases')->whereIn('goods_receipt_id', $receiptIds)->orderBy('id')->get();
        $held = $cases->where('status', ReceiptQuarantineCase::HELD)->sole();
        $batch = $rows['stock_pallets']->sole();
        $movement = $rows['inventory_movements']->sole();

        if ($clients->count() !== 2 || $cases->count() !== 3 || $receiptIds->count() !== 3
            || $cases->where('status', ReceiptQuarantineCase::PENDING)->count() !== 2
            || (int) $cases->where('status', ReceiptQuarantineCase::PENDING)->sum('quantity_units') !== self::PENDING_UNITS + self::OTHER_UNITS
            || (int) $held->quantity_units !== self::HELD_UNITS || (int) $held->stock_pallet_id !== (int) $batch->id
            || (int) $batch->quantity_units !== self::HELD_UNITS || $batch->status !== StockPallet::STATUS_BLOCKED
            || $batch->blocked_reason !== ReceiptQuarantineCase::BATCH_MARKER.$held->id
            || $movement->movement_type !== InventoryMovement::RECEIPT || (int) $movement->units_delta !== self::HELD_UNITS
            || $rows['stock_reservations']->isNotEmpty()) {
            throw new RuntimeException('Las retenciones sintéticas no conservan sus cantidades o el estado WMS.');
        }
        $disk = Storage::disk('local');
        foreach ($cases as $case) {
            if (! str_starts_with($case->evidence_path, 'receipt-quarantine/') || ! $disk->exists($case->evidence_path)
                || ! hash_equals($case->evidence_hash, hash('sha256', $disk->get($case->evidence_path)))) {
                throw new RuntimeException('La evidencia sintética de la retención no concilia.');
            }
        }
        $rows['cases'] = $cases;

        return hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
    }

    private function clients(): Collection
    {
        return Client::query()->whereIn('code', [$this->prefix, $this->prefix.'-CONTROL'])->orderBy('id')->pluck('id');
    }

    private function actor(string $name): User
    {
        return User::query()->where('email', $name.'@mobile-lab.test')->where('active', true)->sole();
    }
}
