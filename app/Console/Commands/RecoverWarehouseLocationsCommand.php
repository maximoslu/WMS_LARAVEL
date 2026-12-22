<?php

namespace App\Console\Commands;

use App\Services\WarehouseVisual\WarehouseResetRecovery;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class RecoverWarehouseLocationsCommand extends Command
{
    protected $signature = 'wms:locations:recover {reference : Identificador del respaldo del reinicio}
        {--apply : Recupera únicamente en un entorno de ensayo testing}';

    protected $description = 'Comprueba la recuperación del catálogo y los vínculos a partir del respaldo de un reinicio';

    public function handle(WarehouseResetRecovery $recovery): int
    {
        $apply = (bool) $this->option('apply');
        if ($apply && ! $this->isolatedDatabase()) {
            $this->error('La recuperación con escritura requiere un recinto aislado de ensayo.');

            return self::FAILURE;
        }
        try {
            $result = $recovery->run((int) $this->argument('reference'), $apply);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(($apply ? 'Recuperado en ensayo' : 'Respaldo comprobado').' · '.$result['warehouse']);
        $this->line(sprintf('Ubicaciones previas %d, partidas %d, referencias por defecto %d, ubicaciones nuevas a retirar %d.',
            $result['locations'], $result['stock'], $result['defaults'], $result['retired']));

        return self::SUCCESS;
    }

    private function isolatedDatabase(): bool
    {
        if (! app()->environment('testing')) {
            return false;
        }
        $connection = DB::connection();
        if ($connection->getDriverName() === 'sqlite') {
            return $connection->getDatabaseName() === ':memory:' || str_starts_with(basename($connection->getDatabaseName()), 'wms_om0202_');
        }

        return $connection->getDriverName() === 'mysql'
            && in_array($connection->getConfig('host'), ['127.0.0.1', 'localhost'], true)
            && preg_match('/\Awms_(?:om0202|recovery)_[a-z0-9_]+\z/D', $connection->getDatabaseName()) === 1;
    }
}
