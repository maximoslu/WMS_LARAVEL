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
    ];

    private const HEADERS = [
        'reference' => ['pedido', 'referencia_pedido', 'codigo_pedido', 'order'],
        'sku' => ['sku', 'referencia', 'articulo', 'codigo_articulo', 'ean'],
        'type' => ['tipo', 'unidad', 'unidad_de_medida'],
        'quantity' => ['cantidad', 'cantidad_solicitada', 'quantity'],
        'recipient' => ['destinatario'],
        'date' => ['fecha', 'fecha_solicitada', 'fecha_de_entrega'],
    ];

    public function __construct(private readonly OrderWorkbook $workbook) {}

    public function read(string $path, string $extension): array
    {
        $records = $extension === 'csv' ? $this->csv($path) : $this->xlsx($path);
        $rows = [];
        $width = 0;
        $mapping = [];
        $ignored = [];
        foreach ($records as $number => $record) {
            if ($number > 501) {
                $this->invalid('El fichero admite hasta 500 filas de datos.');
            }

            $cells = array_map(fn ($value) => $this->text($value), $record);
            if ($number === 1) {
                $width = count($cells);
                [$mapping, $ignored] = $this->mapColumns($cells);

                continue;
            }

            if (array_filter($cells, fn ($value) => $value !== '') === []) {
                continue;
            }

            $overflow = array_filter(array_slice($cells, $width), fn ($value) => $value !== '');
            if ($overflow !== [] || collect($cells)->contains(fn ($value) => mb_strlen($value) > 256)) {
                $this->invalid("La fila $number tiene datos fuera de la cabecera o un campo de más de 256 caracteres.");
            }

            $row = [];
            foreach (self::COLUMNS as $field => $label) {
                $row[$field] = isset($mapping[$field]) ? ($cells[$mapping[$field]] ?? '') : '';
            }
            if (array_filter($row, fn ($value) => $value !== '') === []) {
                $this->invalid("La fila $number tiene datos solo en columnas sin identificar.");
            }

            $rows[$number] = $row;
        }

        if ($rows === []) {
            $this->invalid('El fichero no contiene filas para importar.');
        }

        return ['rows' => $rows, 'ignored' => $ignored];
    }

    private function mapColumns(array $cells): array
    {
        if (count($cells) > 24) {
            $this->invalid('El fichero admite hasta 24 columnas.');
        }

        $mapping = [];
        $ignored = [];
        foreach ($cells as $column => $value) {
            $normalized = Str::slug($value, '_');
            $field = collect(self::HEADERS)->search(fn ($names) => in_array($normalized, $names, true));
            if ($field === false) {
                $ignored[] = $value !== '' ? $value : 'Columna '.($column + 1);

                continue;
            }
            if (isset($mapping[$field])) {
                $this->invalid('La columna '.self::COLUMNS[$field].' está repetida.');
            }
            $mapping[$field] = $column;
        }

        if (array_diff(['reference', 'sku', 'type', 'quantity'], array_keys($mapping)) !== []) {
            $this->invalid('La primera fila debe identificar Pedido, SKU, Tipo y Cantidad.');
        }

        return [$mapping, $ignored];
    }

    private function csv(string $path): \Generator
    {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            $this->invalid('No se pudo leer el CSV.');
        }
        try {
            $separator = ';';
            $width = 0;
            foreach ([';', ',', "\t"] as $candidate) {
                rewind($stream);
                $header = fgetcsv($stream, separator: $candidate, escape: '');
                if (is_array($header) && count($header) > $width) {
                    $separator = $candidate;
                    $width = count($header);
                }
            }

            rewind($stream);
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
