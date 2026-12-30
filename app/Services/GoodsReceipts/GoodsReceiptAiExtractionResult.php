<?php

namespace App\Services\GoodsReceipts;

use Illuminate\Support\Str;

class GoodsReceiptAiExtractionResult
{
    private const QUANTITY_UNITS = ['units', 'boxes', 'packages', 'pallets', 'other'];

    private function __construct(private readonly array $payload) {}

    /** Normalize document observations and keep calculated values separate. */
    public static function fromArray(array $data): self
    {
        $warnings = self::strings($data['warnings'] ?? [], 30, 240);
        $legibility = self::text($data['document_legibility'] ?? null, 20);
        $legibility = in_array($legibility, ['legible', 'partial', 'poor'], true) ? $legibility : null;
        if ($legibility === 'poor') {
            $warnings[] = 'La imagen tiene calidad insuficiente. Adjunta una copia más legible o introduce los datos manualmente.';
        } elseif ($legibility === 'partial') {
            $warnings[] = 'Parte del documento es poco legible. Revisa los datos propuestos.';
        }

        $observations = is_array($data['lines'] ?? null) ? $data['lines'] : [];
        if (count($observations) > 500) {
            $warnings[] = 'El albarán supera las 500 líneas de la propuesta. Comprueba qué líneas faltan en el editor.';
        }
        $lines = [];
        foreach (array_slice($observations, 0, 500) as $line) {
            if (is_array($line) && ($normalized = self::line($line)) !== null) {
                $lines[] = $normalized;
            }
        }

        $documentDate = self::date($data['document_date'] ?? $data['received_date'] ?? null);

        return new self([
            'supplier_name' => self::text($data['supplier_name'] ?? null, 255),
            'supplier_legal_name' => self::text($data['supplier_legal_name'] ?? null, 255),
            'supplier_tax_id' => self::text($data['supplier_tax_id'] ?? null, 60),
            'matched_supplier_id' => null,
            'delivery_note_number' => self::upper($data['delivery_note_number'] ?? null, 150),
            'document_date' => $documentDate,
            // Older callers supplied the documentary date under this name.
            'received_date' => $documentDate,
            'references' => self::strings($data['references'] ?? [], 20, 120),
            'declared_total_units' => self::number($data['declared_total_units'] ?? null),
            'document_legibility' => $legibility,
            'confidence' => self::confidence($data['confidence'] ?? null),
            'warnings' => array_values(array_unique($warnings)),
            'lines' => $lines,
            'provider' => self::text($data['provider'] ?? null, 60),
            'model' => self::text($data['model'] ?? null, 60),
        ]);
    }

    /** @param array<string, mixed> $review */
    public function withReview(array $review): self
    {
        return new self(array_replace($this->payload, $review));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->payload;
    }

    private static function line(array $line): ?array
    {
        $sku = self::upper($line['sku'] ?? null, 100);
        $description = self::text($line['description'] ?? null, 255);
        $lot = self::text($line['lot'] ?? null, 100);
        $quantity = self::quantity($line['reported_quantity'] ?? null);
        $quantityUnit = self::text($line['quantity_unit'] ?? null, 20);
        $quantityUnit = in_array($quantityUnit, self::QUANTITY_UNITS, true) ? $quantityUnit : null;
        $total = self::number($line['total_units'] ?? null);
        if ($total === null && $quantityUnit === 'units') {
            $total = self::number($quantity);
        }
        $unitsPerPallet = self::number($line['units_per_pallet'] ?? null, minimum: 1);
        $declaredFull = self::number($line['full_pallets'] ?? null);
        $physical = self::number($line['physical_pallets_declared'] ?? null, minimum: 1);
        $declaredPeaks = self::peaks($line);
        $declaredPeakTotal = $declaredPeaks === null ? null : array_sum($declaredPeaks);
        $serials = self::strings($line['serial_numbers'] ?? [], 500, 140);
        $warnings = self::strings($line['warnings'] ?? [], 15, 240);

        if ($sku === null && $description === null && $lot === null && $total === null && $quantity === null && $physical === null && $serials === []) {
            return null;
        }

        $computed = $total !== null && $unitsPerPallet !== null
            ? ['full_pallets' => intdiv($total, $unitsPerPallet), 'peak_units' => $total % $unitsPerPallet]
            : null;
        $declaredPackingTotal = $declaredFull !== null && $unitsPerPallet !== null && $declaredPeaks !== null
            ? $declaredFull * $unitsPerPallet + $declaredPeakTotal
            : null;

        $discrepancy = $total !== null && (($declaredPackingTotal !== null && $total !== $declaredPackingTotal)
            || ($quantityUnit === 'units' && $quantity !== null && $quantity !== $total)
            || ($declaredFull !== null && $unitsPerPallet !== null && $declaredFull * $unitsPerPallet > $total));
        if ($discrepancy) {
            $warnings[] = 'La cantidad total y el paletizado declarados no coinciden. Revisa ambas cifras en el documento.';
        }
        if ($total === null) {
            $warnings[] = $quantityUnit !== null && $quantityUnit !== 'units'
                ? 'La cantidad está expresada en otra unidad de medida. Acredita la equivalencia antes de contabilizar unidades.'
                : 'No se ha identificado el total de unidades de producto.';
        }
        if ($sku === null) {
            $warnings[] = 'Falta identificar la referencia del artículo.';
        }
        if ($physical !== null && $declaredFull !== null && $physical < $declaredFull) {
            $warnings[] = 'El documento declara menos palés físicos que palés completos. Revisa el recuento.';
            $discrepancy = true;
        }
        if (count($declaredPeaks ?? []) > 10) {
            $warnings[] = 'Hay más de diez picos declarados. Distribúyelos entre líneas antes de guardar.';
        }
        if (count(array_unique(array_map('mb_strtoupper', $serials))) < count($serials)) {
            $warnings[] = 'El documento repite números de serie en esta línea.';
        }
        if (is_array($line['serial_numbers'] ?? null) && count($line['serial_numbers']) > 500) {
            $warnings[] = 'La línea supera las 500 series de la propuesta. Comprueba y completa la lista antes de guardar.';
        }

        // Derive a complete proposal only if the document omits the corresponding parts.
        $full = $declaredFull ?? ($computed !== null && ($declaredPeaks === null || $declaredPeakTotal === $computed['peak_units'])
            ? $computed['full_pallets'] : null);
        $peaks = $declaredPeaks ?? (
            $computed !== null && ($declaredFull === null || $declaredFull === $computed['full_pallets']) && $computed['peak_units'] > 0
                ? [$computed['peak_units']]
                : []
        );

        return [
            'sku' => $sku,
            'description' => $description,
            'lot' => $lot,
            'serial_numbers' => $serials,
            'reported_quantity' => $quantity,
            'quantity_unit' => $quantityUnit,
            'unit_of_measure_label' => self::text($line['unit_of_measure_label'] ?? null, 40),
            'units_per_pallet' => $unitsPerPallet,
            'total_units' => $total,
            'full_pallets' => $full,
            'peaks' => $peaks,
            'peak_units' => $peaks === [] ? null : array_sum($peaks),
            'declared_full_pallets' => $declaredFull,
            'declared_peaks' => $declaredPeaks,
            'declared_packing_total' => $declaredPackingTotal,
            'physical_pallets_declared' => $physical,
            'calculated' => $computed,
            'discrepancy' => $discrepancy,
            'page' => self::number($line['page'] ?? null, minimum: 1),
            'confidence' => self::confidence($line['confidence'] ?? null),
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    private static function peaks(array $line): ?array
    {
        if (is_array($line['peaks'] ?? null)) {
            return array_values(array_filter(
                array_map(fn (mixed $quantity): ?int => self::number($quantity, minimum: 1), array_slice($line['peaks'], 0, 500)),
                fn (?int $quantity): bool => $quantity !== null,
            ));
        }

        $legacy = self::number($line['peak_units'] ?? null);

        return $legacy === null ? null : ($legacy > 0 ? [$legacy] : []);
    }

    private static function number(mixed $value, int $minimum = 0): ?int
    {
        if (! is_int($value) && (! is_string($value) || ! ctype_digit($value))) {
            return null;
        }

        return (int) $value >= $minimum && (int) $value <= 2147483647 ? (int) $value : null;
    }

    private static function confidence(mixed $value): ?float
    {
        return is_numeric($value) ? max(0, min(1, round((float) $value, 4))) : null;
    }

    private static function quantity(mixed $value): int|float|null
    {
        if (! is_numeric($value) || ! is_finite((float) $value) || (float) $value < 0 || (float) $value > 2147483647) {
            return null;
        }

        $quantity = (float) $value;

        return floor($quantity) === $quantity ? (int) $quantity : $quantity;
    }

    private static function text(mixed $value, int $length): ?string
    {
        $normalized = is_string($value) ? trim($value) : '';

        return $normalized !== '' ? Str::substr($normalized, 0, $length) : null;
    }

    private static function upper(mixed $value, int $length): ?string
    {
        $normalized = self::text($value, $length);

        return $normalized === null ? null : mb_strtoupper($normalized);
    }

    private static function date(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts) !== 1) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
    }

    private static function strings(mixed $values, int $count, int $length): array
    {
        if (! is_array($values)) {
            return [];
        }

        return array_values(array_filter(
            array_map(fn (mixed $value): ?string => self::text($value, $length), array_slice($values, 0, $count)),
            fn (?string $value): bool => $value !== null,
        ));
    }
}
