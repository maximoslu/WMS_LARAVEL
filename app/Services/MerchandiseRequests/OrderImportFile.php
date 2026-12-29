<?php

namespace App\Services\MerchandiseRequests;

use App\Services\ClientPortal\OrderWorkbook;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

final class OrderImportFile
{
    public const COLUMNS = [
        'reference' => 'Pedido',
        'sku' => 'SKU',
        'type' => 'Tipo',
        'quantity' => 'Cantidad',
        'recipient' => 'Destinatario',
        'date' => 'Fecha solicitada',
        'box' => 'Presentación de caja',
        'lot' => 'Lote de caja',
        'location' => 'Ubicación de caja',
    ];

    private const HEADERS = [
        'reference' => ['pedido', 'referencia_pedido', 'codigo_pedido', 'order'],
        'sku' => ['sku', 'referencia', 'articulo', 'codigo_articulo', 'ean'],
        'type' => ['tipo', 'unidad', 'unidad_de_medida'],
        'quantity' => ['cantidad', 'cantidad_solicitada', 'quantity'],
        'recipient' => ['destinatario'],
        'date' => ['fecha', 'fecha_solicitada', 'fecha_de_entrega'],
        'box' => ['presentacion_de_caja', 'presentacion', 'embalaje'],
        'lot' => ['lote_de_caja', 'lote'],
        'location' => ['ubicacion_de_caja', 'ubicacion', 'hueco'],
    ];

    public const EXCLUDE = 'exclude';

    private const REQUIRED = ['reference', 'sku', 'type', 'quantity'];

    public function __construct(private readonly OrderWorkbook $workbook) {}

    public function read(string $path, string $extension): array
    {
        $records = $extension === 'csv' ? $this->csv($path) : $this->xlsx($path);
        $header = [];
        $rows = [];
        foreach ($records as $number => $record) {
            if ($number > 501) {
                $this->invalid('El fichero admite hasta 500 filas de datos.');
            }

            $cells = array_map(fn ($value) => $this->text($value), $record);
            if (collect($cells)->contains(fn ($value) => mb_strlen($value) > 256)) {
                $this->invalid("La fila $number contiene un campo de más de 256 caracteres.");
            }
            if ($number === 1) {
                if (count($cells) > 24) {
                    $this->invalid('El fichero admite hasta 24 columnas.');
                }
                $header = $cells;

                continue;
            }

            if (array_filter($cells, fn ($value) => $value !== '') === []) {
                continue;
            }
            if (array_filter(array_slice($cells, count($header)), fn ($value) => $value !== '') !== []) {
                $this->invalid("La fila $number tiene datos fuera de la cabecera.");
            }

            $rows[$number] = $cells;
        }

        if ($rows === []) {
            $this->invalid('El fichero no contiene filas para importar.');
        }

        return ['header' => $header, 'records' => $rows];
    }

    public function columns(array $source): array
    {
        $suggestions = [];
        $columns = [];
        foreach ($source['header'] as $column => $value) {
            $normalized = Str::slug($value, '_');
            $field = collect(self::HEADERS)->search(fn ($names) => in_array($normalized, $names, true));
            $suggestions[$column] = $field === false ? null : $field;
            $values = array_filter(array_column($source['records'], $column), fn ($value) => $value !== '');
            $columns[$column] = [
                'label' => $value !== '' ? $value : 'Sin encabezado',
                'count' => count($values),
                'example' => $values === [] ? null : reset($values),
            ];
        }

        $counts = array_count_values(array_filter($suggestions));
        foreach ($columns as $column => &$details) {
            $suggested = $suggestions[$column];
            $details['suggested'] = match (true) {
                $suggested !== null && $counts[$suggested] === 1 => $suggested,
                $details['count'] === 0 => self::EXCLUDE,
                default => null,
            };
        }
        unset($details);

        return $columns;
    }

    public function automatic(array $columns): ?array
    {
        $mapping = array_column($columns, 'suggested');
        if (in_array(null, $mapping, true) || array_diff(self::REQUIRED, $mapping) !== []) {
            return null;
        }

        return $mapping;
    }

    public function map(array $source, array $mapping): array
    {
        if (count($mapping) !== count($source['header']) || array_diff_key($source['header'], $mapping) !== []) {
            $this->invalidMapping('Selecciona un campo o excluye explícitamente cada columna del archivo.');
        }

        $targets = array_filter($mapping, fn ($field) => $field !== self::EXCLUDE);
        foreach ($targets as $field) {
            if (! is_string($field) || ! isset(self::COLUMNS[$field])) {
                $this->invalidMapping('Selecciona un campo de pedido válido para cada columna.');
            }
        }
        if (count($targets) !== count(array_unique($targets))) {
            $this->invalidMapping('Asigna cada campo de pedido a una sola columna.');
        }
        if (array_diff(self::REQUIRED, $targets) !== []) {
            $this->invalidMapping('Selecciona las columnas de Pedido, SKU, Tipo y Cantidad.');
        }

        $rows = [];
        foreach ($source['records'] as $number => $cells) {
            $row = array_fill_keys(array_keys(self::COLUMNS), '');
            foreach ($targets as $column => $field) {
                $row[$field] = $cells[$column] ?? '';
            }
            $rows[$number] = $row;
        }

        $ignored = [];
        foreach (array_keys($source['header']) as $column) {
            if ($mapping[$column] === self::EXCLUDE) {
                $ignored[] = 'Columna '.($column + 1).' · '.($source['header'][$column] ?: 'Sin encabezado');
            }
        }

        return ['rows' => $rows, 'ignored' => $ignored, 'mapping' => $mapping];
    }

    private function invalidMapping(string $message): never
    {
        throw ValidationException::withMessages(['mapping' => $message]);
    }

    private function csv(string $path): \Generator
    {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            $this->invalid('No se pudo leer el CSV.');
        }
        try {
            $offset = fread($stream, 3) === "\xEF\xBB\xBF" ? 3 : 0;
            $separator = ';';
            $width = 0;
            foreach ([';', ',', "\t"] as $candidate) {
                fseek($stream, $offset);
                $header = fgetcsv($stream, separator: $candidate, escape: '');
                if (is_array($header) && count($header) > $width) {
                    $separator = $candidate;
                    $width = count($header);
                }
            }

            fseek($stream, $offset);
            for ($number = 1; ($row = fgetcsv($stream, separator: $separator, escape: '')) !== false; $number++) {
                yield $number => $row;
            }
        } finally {
            fclose($stream);
        }
    }

    private function xlsx(string $path): \Generator
    {
        $this->workbook->checkArchive($path);
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        try {
            $reader->open($path);
            $sheets = 0;
            foreach ($reader->getSheetIterator() as $sheet) {
                if (++$sheets !== 1) {
                    $this->invalid('Sube un Excel con una única hoja de pedidos.');
                }

                foreach ($sheet->getRowIterator() as $number => $row) {
                    yield $number => array_map(
                        fn ($cell) => $cell instanceof FormulaCell ? '=FÓRMULA' : $cell->getValue(),
                        $row->getCells(),
                    );
                }
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Exception) {
            $this->invalid('El fichero Excel está dañado o no se puede leer.');
        } finally {
            $reader->close();
        }
    }

    private function text(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        $text = match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'VERDADERO' : 'FALSO',
            is_scalar($value) => (string) $value,
            default => '[Valor no admitido]',
        };
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if (! mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
            $this->invalid('Guarda el fichero CSV con codificación UTF-8 y vuelve a cargarlo.');
        }

        return trim($text);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['workbook' => $message]);
    }
}
