<?php

namespace Tests\Support;

use Generator;
use PDO;
use RuntimeException;

final class StockReconciliation
{
    public const FORMAT = 'maximo.stock-reconciliation.v1';

    /** @param resource $output */
    public static function capture(PDO $pdo, string $mode, $output): void
    {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $coverage = StockReconciliationCoverage::forMode($mode);
        $mysql = $driver === 'mysql';
        if (! $mysql && $driver !== 'sqlite') {
            throw new RuntimeException('Motor fuera del contrato.');
        }

        // PHPUnit may already own the fixture transaction. The CLI always owns its snapshot.
        $ownsTransaction = ! $pdo->inTransaction();
        if ($ownsTransaction) {
            if ($mysql) {
                $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
            } else {
                $pdo->beginTransaction();
            }
        }

        try {
            $digest = hash_init('sha256');
            self::writeHashed($output, $digest, ['format' => self::FORMAT, 'mode' => $mode, 'driver' => $driver, 'coverage' => $coverage]);
            $counts = array_fill_keys(array_keys($coverage), 0);
            $textType = $mysql ? 'CHAR' : 'TEXT';
            $idType = $mysql ? 'UNSIGNED' : 'INTEGER';
            foreach ($coverage as $table => $columns) {
                $projection = implode(', ', array_map(fn (string $column): string => "CAST(`$column` AS $textType) AS `$column`", $columns));
                $statement = $pdo->prepare("SELECT $projection FROM `$table` WHERE `$table`.`id` > CAST(? AS $idType) ORDER BY `$table`.`id` LIMIT 500");
                $lastId = '0';
                do {
                    $statement->execute([$lastId]);
                    $pageSize = 0;
                    while (($values = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
                        $lastId = $values['id'];
                        self::writeHashed($output, $digest, ['table' => $table, 'values' => $values]);
                        $counts[$table]++;
                        $pageSize++;
                    }
                    $statement->closeCursor();
                } while ($pageSize === 500);
            }
            self::write($output, self::encode(['counts' => $counts, 'sha256' => hash_final($digest)]));

            if ($ownsTransaction) {
                $mysql ? $pdo->exec('COMMIT') : $pdo->commit();
            }
        } finally {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $mysql ? $pdo->exec('ROLLBACK') : $pdo->rollBack();
            }
        }
    }

    /** @param resource $before @param resource $after @param resource|null $differences */
    public static function compare($before, $after, $differences = null): array
    {
        [$leftHeader, $leftRaw] = self::read($before);
        [$rightHeader, $rightRaw] = self::read($after);
        if ($leftHeader !== $rightHeader) {
            throw new RuntimeException('Cabeceras incompatibles.');
        }
        $coverage = StockReconciliationCoverage::forMode($leftHeader['mode'] ?? '');
        if ($leftHeader !== ['format' => self::FORMAT, 'mode' => $leftHeader['mode'], 'driver' => $leftHeader['driver'] ?? null, 'coverage' => $coverage]
            || ! in_array($leftHeader['driver'], ['sqlite', 'mysql'], true)) {
            throw new RuntimeException('Cabecera inválida.');
        }

        $left = self::rows($before, $leftRaw, $coverage);
        $right = self::rows($after, $rightRaw, $coverage);
        $counts = [];
        while ($left->valid() || $right->valid()) {
            $old = $left->current();
            $new = $right->current();
            $order = $old === null ? 1 : ($new === null ? -1 : self::order($old, $new));
            if ($order === 0 && $old === $new) {
                $left->next();
                $right->next();

                continue;
            }
            $kind = $order === 0 ? 'changed' : ($order < 0 ? 'removed' : 'added');
            $row = $order <= 0 ? $old : $new;
            $table = $row['table'];
            $counts[$table] ??= ['changed' => 0, 'removed' => 0, 'added' => 0];
            $counts[$table][$kind]++;
            if ($differences !== null) {
                self::write($differences, self::encode([
                    'table' => $table, 'id' => $row['values']['id'], 'change' => $kind,
                    'before' => $order <= 0 ? $old['values'] : null,
                    'after' => $order >= 0 ? $new['values'] : null,
                ]));
            }
            if ($order <= 0) {
                $left->next();
            }
            if ($order >= 0) {
                $right->next();
            }
        }

        return $counts;
    }

    private static function rows($stream, string $header, array $coverage): Generator
    {
        $digest = hash_init('sha256');
        hash_update($digest, $header);
        $counts = array_fill_keys(array_keys($coverage), 0);
        $previous = null;
        while (true) {
            [$row, $raw] = self::read($stream);
            if (isset($row['counts'])) {
                if ($row !== ['counts' => $counts, 'sha256' => hash_final($digest)] || fgetc($stream) !== false) {
                    throw new RuntimeException('Recuento o huella inválidos.');
                }

                return;
            }
            $table = $row['table'] ?? null;
            $values = $row['values'] ?? null;
            if (! is_string($table) || ! isset($coverage[$table]) || ! is_array($values)
                || array_keys($row) !== ['table', 'values'] || array_keys($values) !== $coverage[$table]
                || ! is_string($values['id']) || ! preg_match('/^[1-9][0-9]*$/D', $values['id'])
                || array_filter($values, fn ($value) => $value !== null && ! is_string($value))
                || ($previous !== null && self::order($previous, $row) >= 0)) {
                throw new RuntimeException('Fila inválida o fuera de orden.');
            }
            hash_update($digest, $raw);
            $counts[$table]++;
            $previous = $row;

            yield $row;
        }
    }

    private static function order(array $left, array $right): int
    {
        $leftId = $left['values']['id'];
        $rightId = $right['values']['id'];

        return strcmp($left['table'], $right['table']) ?: (strlen($leftId) <=> strlen($rightId)) ?: strcmp($leftId, $rightId);
    }

    private static function read($stream): array
    {
        $line = fgets($stream);
        if ($line === false || ! str_ends_with($line, "\n")) {
            throw new RuntimeException('Flujo incompleto.');
        }
        $value = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($value)) {
            throw new RuntimeException('Registro inválido.');
        }

        return [$value, $line];
    }

    private static function writeHashed($stream, \HashContext $digest, array $record): void
    {
        $line = self::encode($record);
        self::write($stream, $line);
        hash_update($digest, $line);
    }

    private static function write($stream, string $line): void
    {
        if (fwrite($stream, $line) !== strlen($line)) {
            throw new RuntimeException('Escritura incompleta.');
        }
    }

    private static function encode(array $record): string
    {
        return json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
    }
}
