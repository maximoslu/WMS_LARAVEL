<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('warehouses') || ! Schema::hasTable('locations')) {
            return;
        }

        $warehouses = DB::table('warehouses')
            ->where('code', '23')
            ->where('active', true)
            ->get(['id', 'name']);

        // Entornos nuevos y tests no tienen necesariamente el almacen productivo.
        if ($warehouses->isEmpty()) {
            return;
        }

        if ($warehouses->count() !== 1 || $this->normalizeText($warehouses->first()->name) !== 'NAVE 23') {
            throw new RuntimeException('No se puede crear la matriz CHI: el almacen activo 23 / NAVE 23 no es univoco.');
        }

        $warehouseId = (int) $warehouses->first()->id;
        $expected = $this->expectedLocations();

        DB::transaction(function () use ($warehouseId, $expected): void {
            $existingLocations = DB::table('locations')
                ->where('warehouse_id', $warehouseId)
                ->lockForUpdate()
                ->get(['code', 'active']);
            $seenExpectedCodes = [];

            foreach ($existingLocations as $location) {
                $rawCode = trim((string) $location->code);
                $identity = $this->matrixIdentity($rawCode);

                if (! str_starts_with($identity, 'CHI-')) {
                    continue;
                }

                if (! array_key_exists($identity, $expected)) {
                    throw new RuntimeException('No se puede crear la matriz CHI: existe un codigo CHI inesperado en NAVE 23.');
                }

                if ($rawCode !== $identity) {
                    throw new RuntimeException('No se puede crear la matriz CHI: existe una variante no canonica de '.$identity.'.');
                }

                if (isset($seenExpectedCodes[$identity])) {
                    throw new RuntimeException('No se puede crear la matriz CHI: existe mas de una ubicacion equivalente a '.$identity.'.');
                }

                if (! (bool) $location->active) {
                    throw new RuntimeException('No se puede crear la matriz CHI: la ubicacion '.$identity.' ya existe inactiva.');
                }

                $seenExpectedCodes[$identity] = true;
            }

            $now = now();

            foreach ($expected as $code => $metadata) {
                if (isset($seenExpectedCodes[$code])) {
                    continue;
                }

                DB::table('locations')->insertOrIgnore([
                    'warehouse_id' => $warehouseId,
                    'code' => $code,
                    'name' => $code,
                    'zone' => null,
                    'aisle' => 'CHI',
                    'rack' => $metadata['rack'],
                    'level' => $metadata['level'],
                    'position' => null,
                    'active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $createdCodes = DB::table('locations')
                ->where('warehouse_id', $warehouseId)
                ->whereIn('code', array_keys($expected))
                ->where('active', true)
                ->pluck('code')
                ->all();

            if (count($createdCodes) !== count($expected)) {
                throw new RuntimeException('No se pudo verificar la matriz completa de 40 ubicaciones CHI en NAVE 23.');
            }
        });
    }

    public function down(): void
    {
        // No se eliminan ubicaciones operativas durante un rollback: pueden haber
        // recibido referencias de stock o movimientos despues del despliegue.
    }

    /** @return array<string, array{rack: string, level: string}> */
    private function expectedLocations(): array
    {
        $locations = [];

        foreach (range(1, 8) as $rack) {
            foreach (range('A', 'E') as $level) {
                $locations["CHI-{$rack}-{$level}"] = [
                    'rack' => (string) $rack,
                    'level' => $level,
                ];
            }
        }

        return $locations;
    }

    private function matrixIdentity(mixed $value): string
    {
        $code = $this->normalizeText($value);
        $code = str_replace(['–', '—', '‑', '−'], '-', $code);

        return preg_replace('/\s*-\s*/u', '-', $code) ?? $code;
    }

    private function normalizeText(mixed $value): string
    {
        $value = mb_strtoupper(trim((string) $value));

        return preg_replace('/\s+/u', ' ', $value) ?? $value;
    }
};
