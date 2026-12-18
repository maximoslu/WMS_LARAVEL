<?php

namespace Tests\Support;

use App\Models\GoodsDispatch;
use App\Models\Role;
use App\Models\User;
use App\Services\GoodsDispatches\GoodsDispatchWorkflowService;
use App\Services\GoodsReceipts\GoodsReceiptDocumentStorage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

final class TenantPortabilityPackage
{
    private const FORMAT = 'maximo.tenant-portability.v1';

    public function create(User $actor, string $destination): string
    {
        abort_unless(app()->environment('testing'), 403);

        $entries = DB::transaction(function () use ($actor): array {
            $owner = User::query()->with(['role', 'client'])->find($actor->id);
            abort_unless($owner?->active && $owner->hasRole(Role::CLIENTE)
                && $owner->portal_permissions === null && $owner->client?->active, 403);

            return $this->snapshot($owner);
        });

        $zip = new ZipArchive;
        if ($zip->open($destination, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('No se pudo crear el paquete en un destino vacío.');
        }

        $written = true;
        foreach ($entries as $name => $contents) {
            $written = $zip->addFromString($name, $contents) && $written;
        }
        $closed = $zip->close();
        $hash = $written && $closed ? hash_file('sha256', $destination) : false;
        if ($hash === false) {
            throw new RuntimeException('El paquete no se pudo completar.');
        }

        return $hash;
    }

    /** @return array{manifest: array, data: array, documents: array<string, string>} */
    public function read(string $path, string $expectedHash, string $clientCode): array
    {
        $zip = new ZipArchive;
        if (! is_file($path) || ! hash_equals($expectedHash, (string) hash_file('sha256', $path))
            || $zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('La huella del paquete no coincide.');
        }

        try {
            $manifest = json_decode((string) $zip->getFromName('manifest.json'), true, flags: JSON_THROW_ON_ERROR);
            if (($manifest['format'] ?? null) !== self::FORMAT || ($manifest['client_code'] ?? null) !== $clientCode
                || ! is_array($manifest['entries'] ?? null) || $zip->numFiles !== count($manifest['entries']) + 1) {
                throw new RuntimeException('El formato, el ámbito o el inventario del paquete no coincide.');
            }

            $data = [];
            $documents = [];
            foreach ($manifest['entries'] as $name => $entry) {
                $bytes = $zip->getFromName($name);
                if ($bytes === false || strlen($bytes) !== $entry['bytes'] || ! hash_equals($entry['sha256'], hash('sha256', $bytes))) {
                    throw new RuntimeException('La integridad de una entrada del paquete no coincide.');
                }

                if (preg_match('~^data/([a-z_]+)\.json$~D', $name, $matches)) {
                    $rows = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
                    if (! is_array($rows) || ! array_is_list($rows) || count($rows) !== $entry['rows']) {
                        throw new RuntimeException('El inventario de registros no coincide.');
                    }
                    $data[$matches[1]] = $rows;
                } elseif (preg_match('~^documents/(receipts|dispatches|case_messages|reports)/[1-9][0-9]*$~D', $name)) {
                    $documents[$name] = $bytes;
                } else {
                    throw new RuntimeException('El paquete contiene una entrada inesperada.');
                }
            }

            return ['manifest' => $manifest, 'data' => $data, 'documents' => $documents];
        } finally {
            $zip->close();
        }
    }

    /** @return array<string, string> */
    private function snapshot(User $owner): array
    {
        $clientId = (int) $owner->client_id;
        $tables = $this->tables($clientId);
        $tables['reports'] = $this->rows(DB::table('portal_report_runs')->where('client_id', $clientId)
            ->where('user_id', $owner->id), 'public_id report_types scheduled_for created_at');
        $entries = [];
        $inventory = [];
        foreach ($tables as $name => $rows) {
            $path = 'data/'.Str::snake($name).'.json';
            $entries[$path] = $this->json($rows->all());
            $inventory[$path] = ['rows' => $rows->count()];
        }

        foreach ($this->documents($tables, $clientId) as $path => $document) {
            $entries[$path] = $document['contents'];
            $inventory[$path] = ['name' => $document['name']];
        }

        foreach ($entries as $name => $bytes) {
            $inventory[$name] += ['bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes)];
        }
        $entries['manifest.json'] = $this->json([
            'format' => self::FORMAT,
            'client_code' => $owner->client->code,
            'captured_at' => now()->toIso8601String(),
            'entries' => $inventory,
        ]);

        return $entries;
    }

    /** @return array<string, Collection<int, object>> */
    private function tables(int $clientId): array
    {
        $owned = fn (string $table): Builder => DB::table($table)->where('client_id', $clientId);
        $children = fn (string $table, string $key, Collection $parents): Builder => DB::table($table)->whereIn($key, $parents->pluck('id'));

        $clients = $this->rows(DB::table('clients')->where('id', $clientId), 'code name merchandise_management_mode');
        $items = $this->rows($owned('items'), 'sku description lot units_per_pallet merchandise_management_mode status active');
        $receipts = $this->rows($owned('goods_receipts'), 'receipt_number external_document_number received_at status confirmed_at');
        $orders = $this->rows($owned('merchandise_requests'), 'status portal_reference service_level requested_date prepared_at shipped_at completed_at cancelled_at created_at');
        $dispatches = $this->rows($owned('goods_dispatches'), 'dispatch_number merchandise_request_id shipment_sequence type status sent_at completed_at');
        $returns = $this->rows($owned('return_cases'), 'public_id external_reference kind state authorized_at arrived_at closed_at created_at');
        $cases = $this->rows($owned('portal_cases'), 'public_id subject category status created_at updated_at');

        $receiptLines = $this->rows($children('goods_receipt_lines', 'goods_receipt_id', $receipts), 'goods_receipt_id item_id sku description lot quantity_units units_per_pallet serial_numbers');
        $stock = $this->rows($owned('stock_pallets'), 'item_id goods_receipt_id pallet_code lot quantity_units units_per_pallet full_pallets peaks_count status active');
        $orderLines = $this->rows($children('merchandise_request_lines', 'merchandise_request_id', $orders), 'merchandise_request_id item_id stock_pallet_id line_type lot requested_units required_units prepared_units');
        $dispatchLines = $this->rows($children('goods_dispatch_lines', 'goods_dispatch_id', $dispatches), 'goods_dispatch_id item_id stock_pallet_id source_request_line_id line_type lot requested_units loaded_pallets loaded_peaks loaded_partial_units');
        $allocations = $this->rows($children('goods_dispatch_line_allocations', 'goods_dispatch_line_id', $dispatchLines), 'goods_dispatch_line_id stock_pallet_id lot loaded_pallets loaded_partial_units selected_peaks serial_numbers logistic_unit_codes');
        $serials = $this->rows($children('stock_serials', 'stock_pallet_id', $stock), 'item_id stock_pallet_id goods_receipt_line_id number');
        $units = $this->rows($owned('logistic_units'), 'stock_pallet_id code status kind');
        $reservations = $this->rows($owned('stock_reservations'), 'merchandise_request_id merchandise_request_line_id stock_pallet_id logistic_unit_id remaining_units serials expires_at');
        $reservationEvents = $this->rows($children('stock_reservation_events', 'stock_reservation_id', $reservations), 'stock_reservation_id event before_units after_units created_at');
        $movements = $this->rows($owned('inventory_movements'), 'item_id stock_pallet_id sku lot movement_type units_before units_delta units_after effective_at recorded_at');
        $returnLines = $this->rows($children('return_lines', 'return_case_id', $returns), 'return_case_id expected_units received_units state');
        $returnEvents = $this->rows($children('return_events', 'return_case_id', $returns)->where('visibility', 'client'), 'return_case_id action message created_at');
        $messages = $this->rows($children('portal_case_messages', 'portal_case_id', $cases), 'portal_case_id from_staff body created_at');

        $this->requireScopedReferences($dispatches, ['merchandise_request_id' => $orders]);
        $this->requireScopedReferences($receiptLines, ['item_id' => $items]);
        $this->requireScopedReferences($stock, ['item_id' => $items, 'goods_receipt_id' => $receipts]);
        $this->requireScopedReferences($orderLines, ['item_id' => $items, 'stock_pallet_id' => $stock]);
        $this->requireScopedReferences($dispatchLines, ['item_id' => $items, 'stock_pallet_id' => $stock, 'source_request_line_id' => $orderLines]);
        $this->requireScopedReferences($allocations, ['stock_pallet_id' => $stock]);
        $this->requireScopedReferences($serials, ['item_id' => $items, 'goods_receipt_line_id' => $receiptLines]);
        $this->requireScopedReferences($units, ['stock_pallet_id' => $stock]);
        $this->requireScopedReferences($reservations, ['merchandise_request_id' => $orders, 'merchandise_request_line_id' => $orderLines, 'stock_pallet_id' => $stock, 'logistic_unit_id' => $units]);
        $this->requireScopedReferences($movements, ['item_id' => $items, 'stock_pallet_id' => $stock]);

        return compact('clients', 'items', 'receipts', 'receiptLines', 'stock', 'orders', 'orderLines',
            'dispatches', 'dispatchLines', 'allocations', 'serials', 'units', 'reservations', 'reservationEvents',
            'movements', 'returns', 'returnLines', 'returnEvents', 'cases', 'messages');
    }

    private function rows(Builder $query, string $columns): Collection
    {
        return $query->orderBy('id')->get(['id', ...explode(' ', $columns)]);
    }

    private function requireScopedReferences(Collection $rows, array $relations): void
    {
        foreach ($relations as $key => $owned) {
            if ($rows->pluck($key)->whereNotNull()->diff($owned->pluck('id'))->isNotEmpty()) {
                throw new RuntimeException('El origen contiene una referencia ausente o fuera del titular.');
            }
        }
    }

    private function documents(array $tables, int $clientId): iterable
    {
        $receipts = DB::table('goods_receipts')->whereIn('id', $tables['receipts']->pluck('id'))->whereNotNull('document_path');
        $messages = DB::table('portal_case_messages')->whereIn('id', $tables['messages']->pluck('id'))->whereNotNull('attachment_path');
        $reports = DB::table('portal_report_runs')->whereIn('id', $tables['reports']->pluck('id'));
        $foreignReceipts = DB::table('goods_receipts')->where('client_id', '!=', $clientId);
        $foreignMessages = DB::table('portal_case_messages')->whereNotIn('portal_case_id', $tables['cases']->pluck('id'));
        $foreignReports = DB::table('portal_report_runs')->whereNotIn('id', $tables['reports']->pluck('id'));

        foreach ($receipts->orderBy('id')->get(['id', 'document_path', 'document_original_name']) as $row) {
            $path = $row->document_path;
            $this->requireOwnedFile($path, 'goods-receipts/', $foreignReceipts, 'document_path');
            $disk = app(GoodsReceiptDocumentStorage::class)->resolveDisk($path);
            yield "documents/receipts/{$row->id}" => $this->readDocument($disk, $path, $row->document_original_name);
        }
        $dispatches = GoodsDispatch::query()->where('client_id', $clientId)->whereKey($tables['dispatches']->pluck('id')->all())
            ->whereIn('status', [GoodsDispatch::STATUS_SENT, GoodsDispatch::STATUS_COMPLETED])
            ->with(['client', 'merchandiseRequest', 'lines.item', 'lines.stockPallet', 'lines.allocations'])->orderBy('id')->get();
        foreach ($dispatches as $dispatch) {
            app(GoodsDispatchWorkflowService::class)->ensureDeliveryNoteCanBeGenerated($dispatch);
            // The operational template can include a live DECA access URL. That grant is outside the package.
            $dispatch->setRelation('decaDocument', null);
            yield "documents/dispatches/{$dispatch->id}" => [
                'name' => 'albaran-salida.pdf',
                'contents' => Pdf::loadView('dispatches.delivery-note-pdf', ['dispatch' => $dispatch])->output(),
            ];
        }
        foreach ($messages->orderBy('id')->get(['id', 'attachment_path', 'attachment_name']) as $row) {
            $path = $row->attachment_path;
            $this->requireOwnedFile($path, 'portal-private/attachments/', $foreignMessages, 'attachment_path');
            yield "documents/case_messages/{$row->id}" => $this->readDocument('local', $path, $row->attachment_name);
        }
        foreach ($reports->orderBy('id')->get(['id', 'path']) as $row) {
            $this->requireOwnedFile($row->path, 'portal-private/reports/', $foreignReports, 'path');
            yield "documents/reports/{$row->id}" => $this->readDocument('local', $row->path, 'informe-maximo.xlsx');
        }
    }

    private function requireOwnedFile(string $path, string $prefix, Builder $foreign, string $column): void
    {
        if (! str_starts_with($path, $prefix) || ! preg_match('~^(?:[A-Za-z0-9_-]+/)+[A-Za-z0-9_-]+\.[A-Za-z0-9]+$~D', $path)
            || (clone $foreign)->whereRaw("lower($column) = ?", [strtolower($path)])->exists()) {
            throw new RuntimeException('El origen del documento no es inequívoco para el titular.');
        }
    }

    private function readDocument(?string $disk, string $path, ?string $name): array
    {
        $contents = $disk === null ? null : Storage::disk($disk)->get($path);
        if (! is_string($contents)) {
            throw new RuntimeException('Falta un documento del titular.');
        }

        return ['name' => $name, 'contents' => $contents];
    }

    private function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
