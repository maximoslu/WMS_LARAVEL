<?php

namespace App\Services\ClientPortal;

use App\Models\Client;
use App\Models\Item;
use App\Models\ItemCode;
use App\Models\MerchandiseRequest;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\Stock\LotNormalizer;
use App\Support\Stock\StockLinePayloadResolver;
use App\Support\WmsLineType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use ZipArchive;

final class OrderWorkbook
{
    public const HEADERS = ['PEDIDO', 'SKU', 'TIPO', 'CANTIDAD'];

    private const MAX_ROWS = 501;

    public function __construct(
        private readonly StockLinePayloadResolver $lines,
        private readonly AuditLogService $audit,
    ) {}

    public function read(string $path): array
    {
        $this->checkArchive($path);
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        $rows = [];

        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                if ($sheet->getName() !== 'Pedidos') {
                    continue;
                }

                foreach ($sheet->getRowIterator() as $number => $row) {
                    if ($number > self::MAX_ROWS) {
                        $this->invalid('El fichero admite hasta 500 filas de datos en la hoja Pedidos.');
                    }

                    $values = $row->toArray();
                    while ($values !== [] && end($values) === null) {
                        array_pop($values);
                    }
                    if ($number === 1) {
                        if (array_map(fn ($value) => is_string($value) ? mb_strtoupper(trim($value)) : '', $values) !== self::HEADERS) {
                            $this->invalid('Usa las columnas PEDIDO, SKU, TIPO y CANTIDAD de la plantilla.');
                        }

                        continue;
                    }
                    if ($values === []) {
                        continue;
                    }

                    $text = array_map(fn ($value) => is_string($value) || is_int($value) || is_float($value)
                        ? mb_substr(trim((string) $value), 0, 256)
                        : '', array_slice($values, 0, 4));
                    [$reference, $sku, $type, $quantity] = array_pad($text, 4, '');
                    $formula = collect($row->getCells())->contains(fn ($cell) => $cell instanceof FormulaCell);

                    $rows[$number] = [
                        'reference' => mb_strtoupper($reference),
                        'sku' => $sku,
                        'type' => mb_strtolower($type),
                        'quantity' => $quantity,
                        'formatError' => $formula ? 'Pega valores en lugar de fórmulas.' : (count($values) > 4 ? 'Hay datos fuera de las cuatro columnas.' : null),
                    ];
                }
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Exception) {
            $this->invalid('El fichero Excel está dañado o no se puede leer.');
        } finally {
            $reader->close();
        }

        if ($rows === []) {
            $this->invalid('La hoja Pedidos no contiene filas para importar.');
        }

        return $rows;
    }

    public function inspect(int $clientId, array $rows, bool $matchAlternateCodes = false, bool $includeBoxes = false): array
    {
        $skuKeys = collect($rows)->pluck('sku')->map(fn ($sku) => mb_strtoupper($sku))->unique();
        $columns = $includeBoxes ? ['id', 'sku', 'catalog'] : ['id', 'sku'];
        $items = Item::query()->where('client_id', $clientId)->where('active', true)
            ->whereIn(DB::raw('UPPER(sku)'), $skuKeys)->get($columns)
            ->groupBy(fn (Item $item) => mb_strtoupper($item->sku));
        $alternateItems = collect();
        if ($matchAlternateCodes) {
            $codes = ItemCode::query()->where('client_id', $clientId)->whereIn('value_key', $skuKeys)
                ->get(['item_id', 'value_key']);
            $itemsById = Item::query()->where('client_id', $clientId)->where('active', true)
                ->whereKey($codes->pluck('item_id'))->get($columns)->keyBy('id');
            $alternateItems = $codes->groupBy('value_key')->map(
                fn ($matches) => $matches->pluck('item_id')->unique()->map(fn ($id) => $itemsById->get($id))->filter(),
            );
        }

        $references = collect($rows)->pluck('reference')->unique();
        $existing = MerchandiseRequest::query()->where('client_id', $clientId)
            ->whereIn('portal_reference', $references)->pluck('portal_reference')->flip();
        $seen = [];
        $errors = [];
        $payloads = [];
        $boxLots = $includeBoxes ? collect($rows)->where('type', 'caja')->pluck('lot')
            ->filter(fn ($lot) => $lot !== null && $lot !== '')->map(fn ($lot) => LotNormalizer::normalize($lot))->unique() : collect();
        $boxBatches = $boxLots->isEmpty() ? collect() : StockPallet::query()
            ->where('client_id', $clientId)->where('active', true)->where('status', StockPallet::STATUS_AVAILABLE)
            ->whereNotIn('stock_category', [StockPallet::CATEGORY_BLOCKED, StockPallet::CATEGORY_OBSOLETE, StockPallet::CATEGORY_MISC])
            ->whereIn('item_id', $items->collapse()->concat($alternateItems->collapse())->pluck('id')->unique())
            ->where(function ($query) use ($boxLots): void {
                $query->whereIn('lot', $boxLots);
                if ($boxLots->contains(LotNormalizer::NO_LOT)) {
                    $query->orWhereNull('lot')->orWhereIn(DB::raw('UPPER(TRIM(lot))'), ['', LotNormalizer::NO_LOT, 'SIN LOTE']);
                }
            })->where('quantity_units', '>', 0)
            ->with('location:id,code')->get(['id', 'item_id', 'lot', 'location_id'])->groupBy('item_id');
        $boxes = [];
        $seenBoxes = [];

        foreach ($rows as $number => $row) {
            ['reference' => $reference, 'sku' => $sku, 'type' => $type, 'quantity' => $quantity] = $row;
            $skuKey = mb_strtoupper($sku);
            $matches = $items->get($skuKey, $alternateItems->get($skuKey, collect()));
            $typeCode = match ($type) {
                'pale', 'palé' => WmsLineType::PALLET,
                'unidad' => WmsLineType::UNIT,
                'caja' => $includeBoxes ? 'box' : null,
                default => null,
            };
            $boxName = $row['box'] ?? '';
            $lot = $row['lot'] ?? '';
            $location = $row['location'] ?? '';
            $itemKey = $matchAlternateCodes && $matches->count() === 1 ? 'id:'.$matches->first()->id : 'sku:'.$skuKey;
            $identity = json_encode([$reference, $itemKey, $typeCode, $boxName, LotNormalizer::normalize($lot), mb_strtoupper($location)], JSON_THROW_ON_ERROR);
            $problem = array_filter([
                $row['formatError'],
                ! preg_match('/\A[A-Z0-9][A-Z0-9._-]{0,63}\z/', $reference) ? 'Introduce un código de pedido de hasta 64 caracteres (letras, números, punto, guion o guion bajo).' : null,
                $existing->has($reference) ? 'Ya existe una importación para este código de pedido.' : null,
                $matches->count() !== 1 ? 'SKU no disponible o ambiguo en tu catálogo.' : null,
                $typeCode === null ? ($includeBoxes ? 'Indica PALÉ, UNIDAD o CAJA.' : 'Indica PALÉ o UNIDAD.') : null,
                $typeCode !== 'box' && ($boxName !== '' || $lot !== '' || $location !== '') ? 'Las columnas de caja se aplican solo al tipo CAJA.' : null,
                ! preg_match('/\A[0-9]{1,9}\z/', $quantity) || (int) $quantity < 1 ? 'Indica un entero positivo de hasta nueve cifras.' : null,
                isset($seen[$identity]) ? 'Fila duplicada. Agrupa la cantidad en una sola fila.' : null,
            ]);
            $seen[$identity] = true;
            if ($problem !== []) {
                $errors[$number] = array_values($problem);

                continue;
            }

            $payloads[$reference][$number] = [
                'item_id' => $matches->first()->id,
                'line_type' => $typeCode,
                'quantity' => (int) $quantity,
            ];
            if ($typeCode === 'box') {
                $item = $matches->first();
                $presentation = $item->boxPresentations()[$boxName] ?? null;
                $batches = $boxBatches->get($item->id, collect())->filter(fn (StockPallet $batch) => $batch->lot === LotNormalizer::normalize($lot)
                    && ($location === '' || mb_strtoupper((string) $batch->location?->code) === mb_strtoupper($location)));
                if ($presentation === null || $lot === '' || $batches->count() !== 1) {
                    $errors[$number][] = match (true) {
                        $presentation === null => 'Indica el nombre exacto de una presentación de caja del artículo.',
                        $lot === '' => 'Indica el lote de la caja. Para mercancía sin lote, escribe NO LOTE.',
                        $batches->isEmpty() => 'La referencia y el lote no tienen una partida disponible en esa ubicación.',
                        default => $location === ''
                            ? 'Hay varias partidas para este lote. Indica el código de ubicación.'
                            : 'Hay varias partidas para este lote en la misma ubicación. Selecciona la partida desde el formulario de pedido.',
                    };
                    unset($payloads[$reference][$number]);

                    continue;
                }

                $batch = $batches->first();
                $boxIdentity = json_encode([$reference, $batch->id, $boxName], JSON_THROW_ON_ERROR);
                if (isset($seenBoxes[$boxIdentity])) {
                    $errors[$number][] = 'Fila duplicada. Agrupa las cajas de la misma presentación y partida.';
                    unset($payloads[$reference][$number]);

                    continue;
                }
                $seenBoxes[$boxIdentity] = true;
                $payloads[$reference][$number] += ['stock_pallet_id' => $batch->id, 'box_name' => $boxName, 'box_factor' => $presentation['units_per_box']];
                $boxes[$number] = ['item_id' => $item->id, 'stock_pallet_id' => $batch->id, ...$presentation];
            }
        }

        $orders = [];
        foreach ($payloads as $reference => $payload) {
            $resolved = $this->lines->resolve($clientId, $payload, requireAvailableStock: true, forOrder: true, includeBoxes: $includeBoxes);
            foreach ($resolved['errors'] as $field => $message) {
                $errors[(int) explode('.', $field)[1]][] = $message;
            }
            $orders[$reference] = $resolved['lines'];
        }

        return ['rows' => $rows, 'errors' => $errors, 'orders' => $orders] + ($includeBoxes ? ['boxes' => $boxes] : []);
    }

    public function confirm(User $actor, array $rows): array
    {
        return DB::transaction(function () use ($actor, $rows): array {
            Client::query()->where('active', true)->lockForUpdate()->findOrFail($actor->client_id);
            $preview = $this->inspect($actor->client_id, $rows);
            if ($preview['errors'] !== []) {
                return ['preview' => $preview, 'created' => []];
            }

            $created = [];
            foreach ($preview['orders'] as $reference => $lines) {
                $order = MerchandiseRequest::query()->create([
                    'client_id' => $actor->client_id,
                    'requested_by' => $actor->id,
                    'status' => MerchandiseRequest::STATUS_DRAFT,
                    'portal_reference' => (string) $reference,
                    'delivery_reference' => (string) $reference,
                    'requested_date' => today()->toDateString(),
                ]);
                foreach ($lines as $line) {
                    $order->lines()->create($line);
                }
                $this->audit->record('merchandise_request_draft_saved', 'merchandise_requests', 'Borrador importado desde Excel.',
                    auditable: $order, user: $actor, clientId: $actor->client_id,
                    newValues: ['portal_reference' => $reference, 'line_count' => count($lines)]);
                $created[] = $order;
            }

            return ['preview' => null, 'created' => $created];
        }, 3);
    }

    public function checkArchive(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            $this->invalid('Selecciona un fichero XLSX válido.');
        }
        try {
            $size = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $size += $zip->statIndex($index)['size'];
                if ($size > 16 * 1024 * 1024 || $zip->numFiles > 150) {
                    $this->invalid('El contenido interno del Excel supera el tamaño admitido.');
                }
            }
        } finally {
            $zip->close();
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['workbook' => $message]);
    }
}
