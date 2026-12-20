<?php

namespace App\Services\Training;

use App\Models\Client;
use App\Models\TrainingImportPreview;
use App\Models\TrainingWorkspace;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TrainingSetup
{
    private const TABLE_HEADER = ['referencia', 'codigo', 'ubicacion', 'unidades'];

    public const LAB_TAG = 'regex:/\ALAB-[A-Z0-9][A-Z0-9-]{0,30}\z/';

    public function __construct(private readonly TrainingAccess $access) {}

    public function save(User $actor, int $clientId, int $warehouseId, array $data): TrainingWorkspace
    {
        return DB::transaction(function () use ($actor, $clientId, $warehouseId, $data): TrainingWorkspace {
            Client::query()->lockForUpdate()->findOrFail($clientId);
            $workspace = TrainingWorkspace::query()->firstOrNew(['client_id' => $clientId, 'warehouse_id' => $warehouseId]);
            $workspace = $workspace->exists
                ? TrainingWorkspace::query()->lockForUpdate()->findOrFail($workspace->id)
                : $workspace;
            $this->access->authorize($actor, $workspace, supervisor: true, lock: true);
            $workspace->fill($data);
            $workspace->revision = ($workspace->revision ?? 0) + 1;
            $workspace->save();

            return $workspace;
        }, 3);
    }

    public function preview(User $actor, TrainingWorkspace $workspace, string $csv): TrainingImportPreview
    {
        $this->access->authorize($actor, $workspace, supervisor: true);
        $lines = preg_split('/\r\n|\n|\r/', trim($csv));
        $rows = [];
        $errors = [];
        $seen = [];
        $header = str_getcsv(Str::replaceStart("\xEF\xBB\xBF", '', $lines[0] ?? ''), ';', '"', '');
        if ($header !== self::TABLE_HEADER) {
            $errors[] = ['line' => 1, 'message' => 'Usa la cabecera referencia;codigo;ubicacion;unidades.'];
        }
        foreach (array_slice($lines, 1, 100, true) as $position => $raw) {
            if (trim($raw) === '') {
                continue;
            }

            $columns = array_map(fn ($value): string => trim((string) $value), str_getcsv($raw, ';', '"', ''));
            $line = $position + 1;
            if (count($columns) !== 4) {
                $errors[] = ['line' => $line, 'message' => 'Se esperan cuatro columnas.'];

                continue;
            }

            [$sku, $code, $bin, $units] = $columns;
            if (! preg_match('/\ALAB-[A-Z0-9][A-Z0-9-]{0,30}\z/', $sku)
                || ! preg_match('/\ALAB-[A-Z0-9][A-Z0-9-]{0,30}\z/', $code)
                || ! preg_match('/\ALAB-[A-Z0-9][A-Z0-9-]{0,30}\z/', $bin)) {
                $errors[] = ['line' => $line, 'message' => 'La referencia, el código y la ubicación deben ser identificadores LAB-.'];

                continue;
            }
            if (! preg_match('/\A[0-9]{1,7}\z/', $units) || (int) $units > 1000000) {
                $errors[] = ['line' => $line, 'message' => 'Introduce una cantidad entera entre 0 y 1.000.000.'];

                continue;
            }
            if (isset($seen['sku:'.$sku]) || isset($seen['code:'.$code])) {
                $errors[] = ['line' => $line, 'message' => 'La referencia o el código están repetidos.'];

                continue;
            }
            $seen['sku:'.$sku] = $seen['code:'.$code] = true;
            $rows[] = ['line' => $line, 'sku' => $sku, 'code' => $code, 'bin' => $bin, 'units' => (int) $units];
        }

        if (count($lines) > 101) {
            $errors[] = ['line' => 102, 'message' => 'El ensayo admite como máximo 100 filas.'];
        }
        if ($rows === [] && $errors === []) {
            $errors[] = ['line' => 2, 'message' => 'Incluye al menos una fila de prueba.'];
        }

        return TrainingImportPreview::query()->create([
            'workspace_id' => $workspace->id, 'user_id' => $actor->id, 'public_id' => (string) Str::uuid(),
            'workspace_revision' => $workspace->revision, 'rows' => $rows, 'errors' => $errors,
        ]);
    }

    public function apply(User $actor, int $workspaceId, string $reference): void
    {
        DB::transaction(function () use ($actor, $workspaceId, $reference): void {
            $workspace = TrainingWorkspace::query()->lockForUpdate()->findOrFail($workspaceId);
            $this->access->authorize($actor, $workspace, supervisor: true, lock: true);
            $preview = TrainingImportPreview::query()->where('workspace_id', $workspace->id)
                ->where('user_id', $actor->id)->where('public_id', $reference)->lockForUpdate()->firstOrFail();
            if ($preview->applied_at !== null) {
                return;
            }
            if ($preview->errors !== [] || $preview->workspace_revision !== $workspace->revision) {
                throw ValidationException::withMessages(['csv' => 'Corrige los errores o vuelve a previsualizar la configuración vigente.']);
            }

            $workspace->update(['scenario_items' => $preview->rows, 'revision' => $workspace->revision + 1]);
            $preview->update(['applied_at' => now()]);
        }, 3);
    }
}
