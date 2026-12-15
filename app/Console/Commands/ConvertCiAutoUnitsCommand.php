<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Stock\ConvertCiAutoUnits;
use Illuminate\Console\Command;
use RuntimeException;

final class ConvertCiAutoUnitsCommand extends Command
{
    protected $signature = 'wms:ciauto-units:convert {client : Identificador interno} {code : Código exacto} {--execute : Ejecuta la conversión} {--expect= : Huella de la simulación} {--actor= : ID del usuario de Administración} {--forge-reference= : Referencia de ejecución autorizada en Forge} {--include-deficits : Conserva los negativos y habilita la excepción}';

    protected $description = 'Convierte las referencias P con una simulación vigente y una copia privada verificada';

    public function handle(ConvertCiAutoUnits $conversion): int
    {
        $clientId = filter_var($this->argument('client'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (! $this->option('execute')) {
            return $this->call('wms:ciauto-units:inspect', ['client' => $this->argument('client'), 'code' => $this->argument('code'), '--include-deficits' => $this->option('include-deficits')]);
        }

        $expected = (string) $this->option('expect');
        $actorInput = $this->option('actor');
        $actorId = filter_var($actorInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $actor = $actorId === false ? null : User::query()->find($actorId);
        $forgeReference = $this->option('forge-reference');
        $validReference = is_string($forgeReference) && preg_match('/\A[A-Z0-9][A-Z0-9-]{2,79}\z/', $forgeReference);
        if ($clientId === false || ! preg_match('/\A[0-9a-f]{64}\z/', $expected)
            || ($actorInput !== null && ! $actor) || (! $actor && ! $validReference)
            || ($forgeReference !== null && ! $validReference)) {
            $this->error('Indica el cliente, la huella de la simulación y un operador de Administración o una referencia de Forge.');

            return self::INVALID;
        }

        try {
            $result = $conversion->execute($clientId, $this->argument('code'), $expected, $actor, $forgeReference, (bool) $this->option('include-deficits'));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
