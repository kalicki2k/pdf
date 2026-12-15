<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

/**
 * Class definition table (OpenType Layout Common Table Formats). Glyphs that are not listed are in class 0.
 */
final class ClassDefinitionTable
{
    public static function classOf(OpenTypeReader $reader, int $offset, int $glyphId): int
    {
        $format = $reader->uint16($offset);

        if ($format === 1) {
            $startGlyph = $reader->uint16($offset + 2);
            $glyphCount = $reader->uint16($offset + 4);

            if ($glyphId < $startGlyph || $glyphId >= $startGlyph + $glyphCount) {
                return 0;
            }

            return $reader->uint16($offset + 6 + (($glyphId - $startGlyph) * 2));
        }

        if ($format === 2) {
            $low = 0;
            $high = $reader->uint16($offset + 2) - 1;

            while ($low <= $high) {
                $middle = ($low + $high) >> 1;
                $record = $offset + 4 + ($middle * 6);
                $start = $reader->uint16($record);
                $end = $reader->uint16($record + 2);

                if ($glyphId < $start) {
                    $high = $middle - 1;
                } elseif ($glyphId > $end) {
                    $low = $middle + 1;
                } else {
                    return $reader->uint16($record + 4);
                }
            }
        }

        return 0;
    }
}
