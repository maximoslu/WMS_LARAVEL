<?php

namespace App\Enums;

enum MerchandiseManagementMode: string
{
    case Pallets = 'pallets';
    case Units = 'units';
    case UnitsAndPallets = 'units_and_pallets';

    public function label(): string
    {
        return match ($this) {
            self::Pallets => 'Por palés',
            self::Units => 'Por unidades',
            self::UnitsAndPallets => 'Por unidades y palés',
        };
    }
}
