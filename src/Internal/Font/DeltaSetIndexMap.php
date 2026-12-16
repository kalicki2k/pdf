<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\Exception\InvalidFontException;

/**
 * The map that translates the index of an item, such as a glyph, into the outer and inner index of its delta
 * set in an item variation store.
 */
final class DeltaSetIndexMap
{
    private function __construct(
        private readonly OpenTypeReader $reader,
        private readonly int $firstEntry,
        private readonly int $entryFormat,
        private readonly int $entryCount
    ) {}

    /**
     * Null when the table has a format that is not known, or its entries do not fit in it; its indices are
     * then passed on unchanged.
     */
    public static function load(OpenTypeReader $reader, int $offset): ?self
    {
        if ($offset <= 0) {
            return null;
        }

        try {
            $reader->assertRoom($offset, 4);
            $format = $reader->uint8($offset);
            $entryFormat = $reader->uint8($offset + 1);
            // The count is two bytes long in the first format and four in the other.
            $entryCount = match ($format) {
                0 => $reader->uint16($offset + 2),
                1 => $reader->uint32($offset + 2),
                default => null,
            };

            if ($entryCount === null) {
                return null;
            }

            $map = new self($reader, $offset + ($format === 0 ? 4 : 6), $entryFormat, $entryCount);
            $reader->assertRoom($map->firstEntry, $entryCount * $map->entryLength());
        } catch (InvalidFontException) {
            return null;
        }

        return $map;
    }

    /**
     * The place of the delta set of an item: its outer and its inner index. An item behind the last entry of
     * the map takes the entry of the last one; a map without entries passes the index on.
     *
     * @return array{0:int, 1:int}
     */
    public function map(int $index): array
    {
        if ($this->entryCount === 0) {
            return [$index >> 16, $index & 0xFFFF];
        }

        $entry = 0;
        $offset = $this->firstEntry + (min($index, $this->entryCount - 1) * $this->entryLength());

        // An entry is one to four bytes long, the most significant first; its low bits name the inner index.
        for ($byte = 0, $length = $this->entryLength(); $byte < $length; $byte++) {
            $entry = ($entry << 8) | $this->reader->uint8($offset + $byte);
        }

        $innerBits = ($this->entryFormat & 0x0F) + 1;

        return [$entry >> $innerBits, $entry & ((1 << $innerBits) - 1)];
    }

    private function entryLength(): int
    {
        return (($this->entryFormat >> 4) & 0x03) + 1;
    }
}
