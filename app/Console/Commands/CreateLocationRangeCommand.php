<?php

namespace App\Console\Commands;

use App\Models\Warehouse;
use App\Services\Locations\LocationCatalogService;
use App\Services\Locations\LocationPurgeService;
use Illuminate\Console\Command;

class CreateLocationRangeCommand extends Command
{
    protected $signature = 'wms:locations:create-range
        {--warehouse= : Codigo, nombre o ID del almacen}
        {--type=Calle : Calle, Pasillo, Estanteria, Muelle, Zona o Libre}
        {--from= : Valor inicial numerico}
        {--to= : Valor final numerico}
        {--confirm= : Confirmacion textual para rangos grandes}
        {--dry-run : Muestra el plan sin modificar datos}
        {--apply : Opción antigua de creación, sustituida por el Diseñador de nave}';

    protected $description = 'Previsualiza rangos históricos de ubicaciones.';

    private const DESIGNER_MESSAGE = 'Para crear ubicaciones, guarda la estructura en el Diseñador de nave.';

    public function handle(LocationPurgeService $purge, LocationCatalogService $catalog): int
    {
        if ($this->option('dry-run') && $this->option('apply')) {
            $this->error('Usa --dry-run o --apply, no ambos.');

            return self::FAILURE;
        }

        if ($this->option('apply')) {
            $this->error(self::DESIGNER_MESSAGE);

            return self::FAILURE;
        }

        $warehouse = $purge->resolveWarehouse($this->option('warehouse'));
        if (! $warehouse instanceof Warehouse) {
            $this->error('Indica un almacen valido con --warehouse.');

            return self::FAILURE;
        }

        $from = $this->numericOption('from');
        $to = $this->numericOption('to');

        if ($from === null || $to === null || $from < 0 || $to < 0) {
            $this->error('Indica --from y --to como enteros positivos o cero.');

            return self::FAILURE;
        }

        if ($from > $to) {
            $this->error('El valor --to debe ser mayor o igual que --from.');

            return self::FAILURE;
        }

        $count = $to - $from + 1;

        $result = $catalog->createRange(
            warehouseId: $warehouse->id,
            type: (string) $this->option('type'),
            from: $from,
            to: $to,
            apply: false,
        );

        $this->info('DRY-RUN wms:locations:create-range');
        $this->line('Almacen: '.$warehouse->code.' / '.$warehouse->name);
        $this->line('Tipo: '.$catalog->typeOptions()[$catalog->normalizeType($this->option('type'))]);
        $this->line('Rango: '.$from.'-'.$to.' ('.$count.' ubicaciones)');
        $this->line('Creadas: '.$result['created']);
        $this->line('Ya existentes: '.$result['existing']);
        $this->line('Errores: '.$result['errors']);

        $this->warn(self::DESIGNER_MESSAGE);

        return $result['errors'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function numericOption(string $name): ?int
    {
        $value = $this->option($name);

        return is_numeric($value) ? (int) $value : null;
    }
}
