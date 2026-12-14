<?php

namespace App\Services\Stock;

use App\Models\GoodsReceiptLine;
use App\Models\StockPallet;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class StockSerials
{
    /** @return list<string> */
    public static function parse(?string $text, string $errorKey): array
    {
        $lines = preg_split('/\R/u', $text ?? '');
        if ($lines === false) {
            throw ValidationException::withMessages([$errorKey => 'Los números de serie deben ser texto válido.']);
        }

        $numbers = array_values(array_filter(array_map(trim(...), $lines), fn ($number) => $number !== ''));
        $keys = array_map(self::key(...), $numbers);
        if (count($keys) !== count(array_unique($keys))) {
            throw ValidationException::withMessages([$errorKey => 'Hay números de serie repetidos.']);
        }

        foreach ($numbers as $number) {
            if (mb_strlen($number) > 100 || preg_match('/\p{C}/u', $number)) {
                throw ValidationException::withMessages([$errorKey => 'Cada número de serie debe ocupar hasta 100 caracteres imprimibles.']);
            }
        }

        return $numbers;
    }

    public static function registerReceipt(StockPallet $stock, GoodsReceiptLine $line): void
    {
        self::register($stock, array_map(fn (string $number) => [
            'number' => $number,
            'goods_receipt_line_id' => $line->id,
        ], $line->serial_numbers ?? []), 'goods_receipt');
    }

    /** @param list<array{number:string, goods_receipt_line_id:int}> $serials */
    public static function register(StockPallet $stock, array $serials, string $errorKey): void
    {
        $rows = array_map(fn (array $serial) => $serial + [
            'stock_pallet_id' => $stock->id,
            'item_id' => $stock->item_id,
            'number_key' => self::key($serial['number']),
        ], $serials);

        foreach (array_chunk($rows, 300) as $chunk) {
            try {
                DB::table('stock_serials')->insert($chunk);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([$errorKey => 'Uno de los números de serie ya está en stock para este artículo.']);
            }
        }
    }

    /** @return list<array{number:string, goods_receipt_line_id:int}> */
    public static function take(StockPallet $stock, array $numbers, int $units, string $errorKey, ?int $receiptLineId = null): array
    {
        if (! $stock->serial_tracked && $numbers === []) {
            return [];
        }

        if (! $stock->serial_tracked || $units !== count($numbers) || $units > (int) $stock->getOriginal('quantity_units')) {
            throw ValidationException::withMessages([$errorKey => 'Identifica exactamente un número de serie por unidad de la partida serializada.']);
        }

        $found = collect();
        foreach (array_chunk(array_map(self::key(...), $numbers), 300) as $keys) {
            $found = $found->concat(DB::table('stock_serials')->where('stock_pallet_id', $stock->id)
                ->whereIn('number_key', $keys)
                ->when($receiptLineId !== null, fn ($query) => $query->where('goods_receipt_line_id', $receiptLineId))
                ->lockForUpdate()->get(['id', 'number', 'goods_receipt_line_id']));
        }
        if ($found->count() !== $units) {
            throw ValidationException::withMessages([$errorKey => 'Los números de serie deben estar disponibles en la partida indicada.']);
        }
        foreach ($found->pluck('id')->chunk(300) as $ids) {
            DB::table('stock_serials')->whereIn('id', $ids->all())->delete();
        }

        return $found->map(fn (object $row) => [
            'number' => $row->number,
            'goods_receipt_line_id' => (int) $row->goods_receipt_line_id,
        ])->all();
    }

    private static function key(string $number): string
    {
        return hash('sha256', mb_strtoupper($number));
    }
}
