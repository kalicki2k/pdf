<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

/**
 * Coverage table (OpenType Layout Common Table Formats). Both formats are ordered, so glyphs are found by
 * binary search without building an array of the font's glyph list.
 */
final class CoverageTable
{
    /**
     * Returns the coverage index of a glyph, or null when it is not covered.
     */
    public static function indexOf(OpenTypeReader $reader, int $offset, int $glyphId): ?int
    {
        $format = $reader->uint16($offset);

        if ($format === 1) {
            return self::indexInGlyphArray($reader, $offset + 2, $glyphId);
        }

        if ($format === 2) {
            return self::indexInRangeRecords($reader, $offset + 2, $glyphId);
        }

        return null;
    }

    private static function indexInGlyphArray(OpenTypeReader $reader, int $offset, int $glyphId): ?int
    {
        $low = 0;
        $high = $reader->uint16($offset) - 1;

        while ($low <= $high) {
            $middle = ($low + $high) >> 1;
            $glyph = $reader->uint16($offset + 2 + ($middle * 2));

            if ($glyph === $glyphId) {
                return $middle;
            }

            if ($glyph < $glyphId) {
                $low = $middle + 1;
            } else {
                $high = $middle - 1;
            }
        }

        return null;
    }

    private static function indexInRangeRecords(OpenTypeReader $reader, int $offset, int $glyphId): ?int
    {
        $low = 0;
        $high = $reader->uint16($offset) - 1;

        while ($low <= $high) {
            $middle = ($low + $high) >> 1;
            $record = $offset + 2 + ($middle * 6);
            $start = $reader->uint16($record);
            $end = $reader->uint16($record + 2);

            if ($glyphId < $start) {
                $high = $middle - 1;
            } elseif ($glyphId > $end) {
                $low = $middle + 1;
            } else {
                return $reader->uint16($record + 4) + ($glyphId - $start);
            }
        }

        return null;
    }
}
