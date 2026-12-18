<?php

namespace App\Services\CapacityPlanning;

use App\Models\CapacityScenario;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class CapacityCalibration
{
    public const HEADER = ['escenario', 'nave', 'fecha', 'plazas_cierre', 'plazas_pendientes_al_corte', 'referencia'];

    /** @param resource $file */
    public function compare(CapacityScenario $scenario, array $site, $file, string $source): array
    {
        $header = fgetcsv($file, separator: ';', escape: '');
        if ($header !== false) {
            $header[0] = ltrim((string) $header[0], "\xEF\xBB\xBF");
        }
        if ($header !== self::HEADER) {
            $this->fail('Descarga la plantilla CSV del escenario y conserva su cabecera.');
        }

        $today = today('Europe/Madrid')->toDateString();
        $issued = $scenario->created_at->copy()->setTimezone('Europe/Madrid')->toDateString();
        $expected = array_column($site['days'], null, 'date');
        $sample = [];
        $line = 1;
        while (($row = fgetcsv($file, separator: ';', escape: '')) !== false) {
            $line++;
            if ($row === [null]) {
                continue;
            }
            if (count($row) !== count(self::HEADER)) {
                $this->fail("Fila $line: revisa las columnas de la plantilla.");
            }

            [$scenarioId, $warehouseId, $date, $closing, $late, $reference] = array_map(fn ($value) => trim((string) $value), $row);
            if ($scenarioId !== (string) $scenario->id || $warehouseId !== (string) $site['warehouse_id'] || ! isset($expected[$date])) {
                $this->fail("Fila $line: el escenario, la nave o la fecha no coinciden con la proyección.");
            }
            if (array_key_exists($date, $sample)) {
                $this->fail("Fila $line: la jornada $date está repetida.");
            }
            if ($closing === '' && $late === '' && $reference === '') {
                $sample[$date] = null;

                continue;
            }
            if ($source === 'observed' && $date >= $today) {
                $this->fail("Fila $line: la jornada observada debe estar cerrada.");
            }
            if (! preg_match('/\A[0-9]{1,8}\z/', $closing) || ! preg_match('/\A[0-9]{1,8}\z/', $late)
                || $reference === '' || ! mb_check_encoding($reference, 'UTF-8') || mb_strlen($reference) > 160) {
                $this->fail("Fila $line: indica dos cantidades enteras no negativas y la referencia de la evidencia.");
            }

            $day = $expected[$date];
            $sample[$date] = [
                'date' => $date, 'reference' => $reference, 'prospective' => $date > $issued,
                'closing_expected' => $day['closing_places'], 'closing_observed' => (int) $closing,
                'late_expected' => $day['work']['late_at_cut'], 'late_observed' => (int) $late,
            ];
        }

        ksort($sample);
        $rows = collect(array_values(array_filter($sample)));

        return [
            'rows' => $rows,
            'source' => $source,
            'prospective' => $this->score($rows->where('prospective', true)),
            'retrospective' => $this->score($rows->where('prospective', false)),
            'minimum_days' => ObservedOperations::MINIMUM_DAYS,
        ];
    }

    private function score(Collection $rows): array
    {
        $enough = $rows->count() >= ObservedOperations::MINIMUM_DAYS;

        return [
            'days' => $rows->count(),
            'mae_closing' => $enough ? round($rows->avg(fn (array $row) => abs($row['closing_observed'] - $row['closing_expected'])), 2) : null,
            'mae_late' => $enough ? round($rows->avg(fn (array $row) => abs($row['late_observed'] - $row['late_expected'])), 2) : null,
        ];
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['sample' => $message]);
    }
}
