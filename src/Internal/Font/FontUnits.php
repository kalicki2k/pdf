<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

/**
 * Values from the tables of a font are in its units per em; a PDF measures text in thousandths of the font
 * size.
 */
final class FontUnits
{
    private function __construct() {}

    /**
     * Rounds half a unit up, as shaping engines do, so that a negative half becomes the next larger number.
     */
    public static function toThousandths(int $value, int $unitsPerEm): int
    {
        $scaled = ($value * 1000) + intdiv($unitsPerEm, 2);
        $whole = intdiv($scaled, $unitsPerEm);

        if ($scaled < 0 && $scaled % $unitsPerEm !== 0) {
            return $whole - 1;
        }

        return $whole;
    }
}
