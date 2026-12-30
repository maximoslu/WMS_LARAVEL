<?php

declare(strict_types=1);

namespace App\Services\Locations\Eligibility;

use InvalidArgumentException;

final readonly class LocationMeasures
{
    /** @param  array<string, int|null>  $amounts  Null marks an applicable axis with unknown measurement. */
    public function __construct(
        public array $amounts = [],
        public ?int $lengthMm = null,
        public ?int $widthMm = null,
        public ?int $heightMm = null,
        public ?string $orientation = null,
        public bool $physicalLoadKnown = true,
        public ?int $pallets = null,
    ) {
        if ($pallets !== null && $pallets < 0) {
            throw new InvalidArgumentException('El número de palés no puede ser negativo.');
        }
        foreach ($amounts as $unit => $amount) {
            if (! in_array($unit, ['product_units', 'logistic_units', 'weight_g', 'volume_cm3'], true)
                || ($amount !== null && (! is_int($amount) || $amount < 0))) {
                throw new InvalidArgumentException('La medida debe usar una unidad conocida y un entero no negativo.');
            }
        }

        foreach ($this->dimensions() as $size) {
            if ($size !== null && $size <= 0) {
                throw new InvalidArgumentException('Las dimensiones acreditadas deben ser positivas.');
            }
        }
    }

    /** @return array<string, int|null> */
    public function dimensions(): array
    {
        return [
            'length_mm' => $this->lengthMm,
            'width_mm' => $this->widthMm,
            'height_mm' => $this->heightMm,
        ];
    }
}
