<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\Exception\InvalidFontException;

/**
 * The legacy `kern` table, which older TrueType fonts carry instead of a GPOS `kern` feature. Its horizontal
 * subtables of format 0 (pairs) and format 2 (classes) are read.
 */
final class LegacyKernTable
{
    // The subtable of a table of version 0 carries the format in the high byte of its coverage word and
    // flags in the low one. A table of version 1.0 carries a coverage byte and a format byte of their own.
    private const int COVERAGE_HORIZONTAL = 0x0001;
    private const int COVERAGE_CROSS_STREAM = 0x0004;
    private const int COVERAGE_VARIATION = 0x0080;
    private const int COVERAGE_AAT_VERTICAL = 0x80;
    private const int COVERAGE_AAT_CROSS_STREAM = 0x40;
    private const int COVERAGE_AAT_VARIATION = 0x20;

    /** @var list<array{format:int, start:int, data:int}> format, the start of the subtable and where its data begins */
    private array $subtables = [];

    /**
     * @param list<array{format:int, start:int, data:int}> $subtables
     */
    private function __construct(
        private readonly OpenTypeReader $reader,
        array $subtables
    ) {
        $this->subtables = $subtables;
    }

    public static function load(OpenTypeReader $fontReader): ?self
    {
        $table = $fontReader->table('kern');

        if ($table === null || $table['length'] < 4) {
            return null;
        }

        $reader = $fontReader->within($table['offset'], $table['length']);
        $subtables = [];

        try {
            $majorVersion = $reader->uint16($table['offset']);

            if ($majorVersion === 0) {
                $subtableCount = $reader->uint16($table['offset'] + 2);
                $cursor = $table['offset'] + 4;
                $headerLength = 6;
            } elseif ($majorVersion === 1) {
                $subtableCount = $reader->uint32($table['offset'] + 2);
                $cursor = $table['offset'] + 8;
                $headerLength = 8;
            } else {
                return null;
            }

            for ($index = 0; $index < $subtableCount; $index++) {
                if ($majorVersion === 0) {
                    $length = $reader->uint16($cursor + 2);
                    $coverage = $reader->uint16($cursor + 4);
                    $format = $coverage >> 8;
                    $data = $cursor + 6;
                    $horizontal = ($coverage & (self::COVERAGE_HORIZONTAL | self::COVERAGE_CROSS_STREAM | self::COVERAGE_VARIATION))
                        === self::COVERAGE_HORIZONTAL;
                } else {
                    $length = $reader->uint32($cursor);
                    $coverage = $reader->uint8($cursor + 4);
                    $format = $reader->uint8($cursor + 5);
                    $data = $cursor + 8;
                    $horizontal = ($coverage & (self::COVERAGE_AAT_VERTICAL | self::COVERAGE_AAT_CROSS_STREAM | self::COVERAGE_AAT_VARIATION)) === 0;
                }

                if ($horizontal && ($format === 0 || $format === 2)) {
                    $subtables[] = ['format' => $format, 'start' => $cursor, 'data' => $data];
                }

                // The length of a subtable counts its header.
                $cursor += max($length, $headerLength);
            }
        } catch (InvalidFontException) {
            // A subtable that cannot be read is left out; the ones before it stay usable.
        }

        return $subtables === [] ? null : new self($reader, $subtables);
    }

    /**
     * The kerning between two adjacent glyphs in font units, summed over the horizontal subtables.
     */
    public function adjustment(int $leftGlyph, int $rightGlyph): int
    {
        // Every subtable adds to the adjustment. A layout engine splits the value between both glyphs, which
        // places the outlines the same and only moves the boundary between the two glyph cells.
        $adjustment = 0;

        try {
            foreach ($this->subtables as $subtable) {
                $adjustment += $subtable['format'] === 0
                    ? $this->pairAdjustment($subtable['data'], $leftGlyph, $rightGlyph)
                    : $this->classAdjustment($subtable['start'], $leftGlyph, $rightGlyph);
            }
        } catch (InvalidFontException) {
            // A value that lies outside the table is taken as none.
        }

        return $adjustment;
    }

    /**
     * Format 0 sorts its pairs by left and then by right glyph, which allows a binary search.
     */
    private function pairAdjustment(int $data, int $leftGlyph, int $rightGlyph): int
    {
        $reader = $this->reader;
        $pairCount = $reader->uint16($data);

        $reader->assertRoom($data + 8, $pairCount * 6);

        $low = 0;
        $high = $pairCount - 1;

        while ($low <= $high) {
            $middle = ($low + $high) >> 1;
            $pair = $data + 8 + ($middle * 6);
            $left = $reader->uint16($pair);

            if ($left < $leftGlyph || ($left === $leftGlyph && $reader->uint16($pair + 2) < $rightGlyph)) {
                $low = $middle + 1;
            } elseif ($left > $leftGlyph || $reader->uint16($pair + 2) > $rightGlyph) {
                $high = $middle - 1;
            } else {
                return $reader->int16($pair + 4);
            }
        }

        return 0;
    }

    /**
     * Format 2 keeps a value per row of a left glyph class and column of a right glyph class. Its offsets
     * count from the start of the subtable, and the class tables hold byte offsets of their own: a left
     * glyph names where its row begins, a right glyph where its column begins within the row, so that the
     * value lies where both add up. A glyph that its class table does not name takes no part.
     */
    private function classAdjustment(int $subtable, int $leftGlyph, int $rightGlyph): int
    {
        $reader = $this->reader;
        $left = $this->classOffset($subtable + $reader->uint16($subtable + 8), $leftGlyph);
        $right = $this->classOffset($subtable + $reader->uint16($subtable + 10), $rightGlyph);

        if ($left === null || $right === null || $left + $right < $reader->uint16($subtable + 12)) {
            return 0;
        }

        return $reader->int16($subtable + $left + $right);
    }

    /**
     * The byte offset that a class table of format 2 names a glyph, or null when it names none for it. The
     * class 1 is kept for glyphs that lie outside of a table.
     */
    private function classOffset(int $classTable, int $glyphId): ?int
    {
        $reader = $this->reader;
        $firstGlyph = $reader->uint16($classTable);
        $glyphCount = $reader->uint16($classTable + 2);

        if ($glyphId < $firstGlyph || $glyphId >= $firstGlyph + $glyphCount) {
            return null;
        }

        $reader->assertRoom($classTable + 4, $glyphCount * 2);

        $offset = $reader->uint16($classTable + 4 + (($glyphId - $firstGlyph) * 2));

        return $offset === 1 ? null : $offset;
    }
}
