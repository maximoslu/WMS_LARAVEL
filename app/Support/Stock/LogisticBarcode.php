<?php

namespace App\Support\Stock;

use App\Models\LogisticUnit;
use InvalidArgumentException;

final class LogisticBarcode
{
    // Code 39 character encodings for the internal WMS alphabet.
    private const PATTERNS = [
        0x034, 0x121, 0x061, 0x160, 0x031, 0x130, 0x070, 0x025, 0x124, 0x064,
        0x109, 0x049, 0x148, 0x019, 0x118, 0x058, 0x1C0, 0x142, 0x046, 0x085, 0x094,
    ];

    public static function svg(string $code): string
    {
        if (! preg_match('/\A'.LogisticUnit::CODE_PATTERN.'\z/', $code)) {
            throw new InvalidArgumentException('Matrícula interna no válida.');
        }

        return self::render($code, self::layout($code));
    }

    public static function packingSvg(string $code): string
    {
        return self::render($code, self::packingBars($code));
    }

    /** @return array{width: int, bars: list<array{x: int, width: int}>} */
    public static function packingBars(string $code): array
    {
        if (! preg_match('/\APKG-[0-9A-F]{32}\z/', $code)) {
            throw new InvalidArgumentException('Código interno de bulto no válido.');
        }

        return self::layout($code);
    }

    public static function toteSvg(string $code): string
    {
        if (! preg_match('/\ACUB-[0-9]+-[0-9]{2}\z/', $code)) {
            throw new InvalidArgumentException('Código interno de cubeta no válido.');
        }

        return self::render($code, self::layout($code));
    }

    public static function supportsLocation(string $code): bool
    {
        return preg_match('/\A[A-Z0-9-]{1,48}\z/D', $code) === 1;
    }

    public static function locationSvg(string $code): string
    {
        if (! self::supportsLocation($code)) {
            throw new InvalidArgumentException('Código de ubicación no válido.');
        }

        return self::render($code, self::layout($code));
    }

    /** @param  array{width: int, bars: list<array{x: int, width: int}>}  $layout */
    private static function render(string $code, array $layout): string
    {
        $marks = '';
        foreach ($layout['bars'] as $bar) {
            $marks .= '<rect x="'.$bar['x'].'" width="'.$bar['width'].'" height="80"/>';
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$layout['width'].' 80" role="img" aria-label="Code 39: '.$code.'">'.$marks.'</svg>';
    }

    /** @return array{width: int, bars: list<array{x: int, width: int}>} */
    private static function layout(string $code): array
    {
        $extra = ['G' => 0x00D, 'H' => 0x10C, 'I' => 0x04C, 'J' => 0x01C,
            'K' => 0x103, 'L' => 0x043, 'M' => 0x142, 'N' => 0x013, 'O' => 0x112,
            'P' => 0x052, 'Q' => 0x007, 'R' => 0x106, 'T' => 0x016, 'U' => 0x181, 'V' => 0x0C1,
            'X' => 0x091, 'Y' => 0x190, 'Z' => 0x0D0];
        $x = 12;
        $bars = [];
        foreach (str_split('*'.$code.'*') as $character) {
            $pattern = $extra[$character] ?? self::PATTERNS[strpos('0123456789ABCDEFWMS-*', $character)];
            for ($element = 0; $element < 9; $element++) {
                $width = ($pattern & (1 << (8 - $element))) !== 0 ? 3 : 1;
                if ($element % 2 === 0) {
                    $bars[] = ['x' => $x, 'width' => $width];
                }
                $x += $width;
            }
            $x++;
        }

        return ['width' => $x + 12, 'bars' => $bars];
    }
}
