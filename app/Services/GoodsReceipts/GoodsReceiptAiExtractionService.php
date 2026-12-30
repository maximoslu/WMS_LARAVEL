<?php

namespace App\Services\GoodsReceipts;

use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;

class GoodsReceiptAiExtractionService
{
    public function __construct(private readonly GoodsReceiptAiExtractorInterface $extractor) {}

    public function extractFromDocument(GoodsReceipt $receipt): GoodsReceiptAiExtractionResult
    {
        if (! config('services.openai.receipt_enabled', false)) {
            throw new RuntimeException('Interpretación IA pendiente de activar en configuración.');
        }

        $result = $this->extractor->extractFromDocument($receipt);
        $payload = $result->toArray();
        $warnings = $payload['warnings'];
        $supplier = $this->matchSupplier($receipt, $payload);
        $supplierId = $supplier?->id;

        if (($payload['supplier_name'] || $payload['supplier_legal_name'] || $payload['supplier_tax_id']) && $supplierId === null) {
            $warnings[] = 'El proveedor detectado no coincide automaticamente con un proveedor activo del cliente. Revisa la cabecera antes de aplicar.';
        } elseif ($supplier !== null && $this->normalizeTaxId($payload['supplier_tax_id']) === '' && ! in_array(
            $this->normalizeSupplierName($supplier->name),
            $this->documentSupplierNames($payload),
            true,
        )) {
            $warnings[] = 'La coincidencia del proveedor es parcial. Comprueba el nombre antes de aceptarlo.';
        }
        if ($payload['confidence'] !== null && $payload['confidence'] < 0.6) {
            $warnings[] = 'La confianza general es baja. Comprueba los campos con el albarán.';
        }

        $lines = $this->reconcileLines($receipt, $payload['lines']);
        if ($lines->isEmpty()) {
            $warnings[] = 'La IA no ha identificado líneas utilizables en el albarán.';
        }
        $subtotal = $lines->isNotEmpty() && $lines->every(fn (array $line): bool => $line['total_units'] !== null)
            ? $lines->sum('total_units') : null;
        if ($subtotal !== null && $payload['declared_total_units'] !== null && $subtotal !== $payload['declared_total_units']) {
            $warnings[] = 'El total general del documento difiere de la suma de las unidades de las líneas.';
        }

        $possibleDuplicate = $this->possibleDuplicate($receipt, $payload['delivery_note_number'], $supplierId);
        if ($possibleDuplicate) {
            $warnings[] = 'Hay otra entrada del cliente con el número de albarán detectado. Comprueba si es un duplicado.';
        }

        $conflicts = $this->headerConflicts($receipt, $payload, $supplierId);
        if ($conflicts !== []) {
            $warnings[] = 'Hay diferencias con la cabecera del borrador. Revisa las sugerencias antes de cambiarla.';
        }

        $references = $lines->map(fn (array $line): ?string => $line['sku'] ?? $line['description'])
            ->filter()->unique()->count();

        return $result->withReview([
            'matched_supplier_id' => $supplierId,
            'matched_supplier_name' => $supplier?->name,
            'possible_duplicate' => $possibleDuplicate,
            'header_conflicts' => $conflicts,
            'summary' => [
                'references' => $references,
                'pallets_declared' => $lines->whereNotNull('physical_pallets_declared')->sum('physical_pallets_declared'),
                'partial_quantities' => $lines->sum(fn (array $line): int => count($line['declared_peaks'] ?? [])),
                'matched_references' => $lines->whereNotNull('matched_item_id')->unique('matched_item_id')->count(),
                'pending_lines' => $lines->filter(fn (array $line): bool => $line['requires_review'])->count(),
                'subtotal_units' => $subtotal,
            ],
            'lines' => $lines->all(),
            'warnings' => array_values(array_unique($warnings)),
        ]);
    }

    private function reconcileLines(GoodsReceipt $receipt, array $lines): Collection
    {
        $skus = array_values(array_unique(array_filter(array_column($lines, 'sku'))));
        $items = $skus === [] ? collect() : Item::query()
            ->where('client_id', $receipt->client_id)
            ->where('active', true)
            ->whereIn('sku', $skus)
            ->where('status', Item::STATUS_ACTIVE)
            ->get(['id', 'sku', 'description'])
            ->keyBy(fn (Item $item): string => mb_strtoupper($item->sku));

        return collect($lines)->map(function (array $line) use ($items): array {
            $item = $items->get($line['sku']);
            if ($item === null && $line['sku'] !== null) {
                $line['warnings'][] = 'La referencia no coincide con un artículo activo del cliente.';
            }
            if ($line['confidence'] !== null && $line['confidence'] < 0.6) {
                $line['warnings'][] = 'Lectura de baja confianza. Comprueba esta línea.';
            }

            return $line + [
                'matched_item_id' => $item?->id,
                'matched_item_description' => $item?->description,
                'requires_review' => $line['warnings'] !== [],
            ];
        });
    }

    private function matchSupplier(GoodsReceipt $receipt, array $payload): ?Supplier
    {
        $names = $this->documentSupplierNames($payload);
        $taxId = $this->normalizeTaxId($payload['supplier_tax_id']);
        if ($names === [] && $taxId === '') {
            return null;
        }

        $suppliers = Supplier::query()
            ->where('active', true)
            ->where(fn (Builder $query) => $query->whereNull('client_id')->orWhere('client_id', $receipt->client_id))
            ->get(['id', 'name', 'tax_id']);

        $byTax = $taxId === '' ? collect() : $suppliers->filter(fn (Supplier $supplier): bool => $this->normalizeTaxId($supplier->tax_id) === $taxId);
        if ($byTax->isNotEmpty()) {
            return $byTax->count() === 1 ? $byTax->first() : null;
        }

        $byName = $suppliers->filter(fn (Supplier $supplier): bool => in_array($this->normalizeSupplierName($supplier->name), $names, true)
            && ($taxId === '' || $this->normalizeTaxId($supplier->tax_id) === ''));

        if ($byName->isNotEmpty() || $taxId !== '') {
            return $byName->count() === 1 ? $byName->first() : null;
        }

        $byAlias = $suppliers->filter(function (Supplier $supplier) use ($names): bool {
            $catalogName = $this->normalizeSupplierName($supplier->name);
            if (strlen($catalogName) < 4) {
                return false;
            }

            return collect($names)->contains(fn (string $detected): bool => strlen($detected) >= 4
                && (str_contains(' '.$catalogName.' ', ' '.$detected.' ') || str_contains(' '.$detected.' ', ' '.$catalogName.' ')));
        });

        return $byAlias->count() === 1 ? $byAlias->first() : null;
    }

    private function documentSupplierNames(array $payload): array
    {
        return array_filter([
            $this->normalizeSupplierName($payload['supplier_name']),
            $this->normalizeSupplierName($payload['supplier_legal_name']),
        ]);
    }

    private function possibleDuplicate(GoodsReceipt $receipt, ?string $number, ?int $supplierId): bool
    {
        if ($number === null) {
            return false;
        }

        return GoodsReceipt::query()
            ->where('client_id', $receipt->client_id)->whereKeyNot($receipt->id)
            ->where('status', '<>', GoodsReceipt::STATUS_CANCELLED)
            ->when($supplierId, fn (Builder $query, int $id) => $query->where(
                fn (Builder $scope) => $scope->whereNull('supplier_id')->orWhere('supplier_id', $id)
            ))
            ->where(fn (Builder $query) => $query
                ->whereRaw('UPPER(receipt_number) = ?', [$number])
                ->orWhereRaw('UPPER(external_document_number) = ?', [$number]))
            ->exists();
    }

    private function headerConflicts(GoodsReceipt $receipt, array $payload, ?int $supplierId): array
    {
        $existing = [
            'supplier_id' => $receipt->supplier_id,
            'receipt_number' => mb_strtoupper(trim((string) $receipt->receipt_number)) ?: null,
            'document_date' => $receipt->document_date?->format('Y-m-d'),
        ];
        $detected = [
            'supplier_id' => $supplierId,
            'receipt_number' => $payload['delivery_note_number'],
            'document_date' => $payload['document_date'],
        ];

        return array_keys(array_filter($detected, fn (mixed $value, string $key): bool => $value !== null
            && $existing[$key] !== null && $value !== $existing[$key], ARRAY_FILTER_USE_BOTH));
    }

    private function normalizeSupplierName(?string $value): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/i', ' ', Str::upper(Str::ascii((string) $value))));
    }

    private function normalizeTaxId(?string $value): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $value));
    }
}
