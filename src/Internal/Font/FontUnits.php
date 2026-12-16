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
     * The exact value in thousandths, which text is measured and drawn with, as a layout engine does it.
     */
    public static function inThousandths(int|float $value, int $unitsPerEm): float
    {
        return $value * 1000 / $unitsPerEm;
    }

    /**
     * Rounds half a unit up, so that a negative half becomes the next larger number; for the values that a
     * PDF states as whole thousandths.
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
