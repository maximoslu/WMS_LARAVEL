<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Stock\ConvertCiAutoUnits;
use Illuminate\Console\Command;
use RuntimeException;

final class ConvertCiAutoUnitsCommand extends Command
{
    protected $signature = 'wms:ciauto-units:convert {client : Identificador interno} {code : Código exacto} {--execute : Ejecuta la conversión} {--expect= : Huella de la simulación} {--actor= : ID del usuario de Administración}';

    protected $description = 'Convierte las referencias P con una simulación vigente y una copia privada verificada';

    public function handle(ConvertCiAutoUnits $conversion): int
    {
        $clientId = filter_var($this->argument('client'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (! $this->option('execute')) {
            return $this->call('wms:ciauto-units:inspect', ['client' => $this->argument('client'), 'code' => $this->argument('code')]);
        }

        $expected = (string) $this->option('expect');
        $actorId = filter_var($this->option('actor'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $actor = $actorId === false ? null : User::query()->find($actorId);
        if ($clientId === false || ! preg_match('/\A[0-9a-f]{64}\z/', $expected) || ! $actor) {
            $this->error('Indica el cliente, la huella de la simulación y un usuario de Administración.');

            return self::INVALID;
        }

        try {
            $result = $conversion->execute($clientId, $this->argument('code'), $expected, $actor);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
