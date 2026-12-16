<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\Exception\InvalidFontException;

use function in_array;

/**
 * Applies the lookups of a GPOS table that move glyphs horizontally: single and pair adjustments, directly
 * or when a context matches. Vertical placement and the attachment of marks are not part of a PDF line of
 * text and are left to the glyph outlines.
 */
final class GlyphPositioning
{
    /** @var array<int, true> */
    private array $disabledLookups = [];

    /** @var array<int, array<int, array{0:float,1:float,2:float,3:float}>> for each pair set, by its offset, the values of its pairs */
    private array $pairValuesBySet = [];

    /** The lookup type of the extension, which points at the subtable of another type. */
    private const int EXTENSION_TYPE = 9;
    private const int CONTEXT_TYPE = 7;
    private const int CHAIN_CONTEXT_TYPE = 8;

    /** @var array<int, array<int, true>> the glyphs a coverage table holds, by its offset */
    private array $coverages = [];
    /** @var array<int, array<int, true>> the glyphs a lookup starts with, by its index */
    private array $covered = [];

    private function __construct(
        private readonly OpenTypeReader $reader,
        private readonly OpenTypeLayoutTable $table,
        private readonly ?EvaluatedVariationStore $positioningStore
    ) {}

    /**
     * @param null|EvaluatedVariationStore $positioningStore the variation store of the `GDEF` table at the location of the instance, which the variation indexes of the value records point into
     */
    public static function load(OpenTypeReader $fontReader, ?VariationLocation $location = null, ?EvaluatedVariationStore $positioningStore = null): ?self
    {
        $table = OpenTypeLayoutTable::load($fontReader, 'GPOS', $location, $positioningStore);

        return $table === null ? null : new self($table->reader(), $table, $positioningStore);
    }

    public function table(): OpenTypeLayoutTable
    {
        return $this->table;
    }

    public function isDisabled(int $lookupIndex): bool
    {
        return isset($this->disabledLookups[$lookupIndex]);
    }

    /**
     * Stops applying a lookup whose data turned out to be broken. The rest of the font stays usable.
     */
    public function disable(int $lookupIndex): void
    {
        $this->disabledLookups[$lookupIndex] = true;
    }

    /**
     * Whether a glyph of a run is one a lookup starts with: a lookup that starts with none of the glyphs of a
     * run changes nothing in it.
     *
     * @param array<int, true> $glyphs the glyphs of the run
     */
    public function touches(array $glyphs, int $lookupIndex): bool
    {
        return array_intersect_key($this->covered($lookupIndex), $glyphs) !== [];
    }

    /**
     * The glyphs a lookup starts with: those in the coverage of a subtable of it. At any other glyph the lookup
     * is not tried.
     *
     * @return array<int, true>
     */
    public function covered(int $lookupIndex): array
    {
        if (!isset($this->covered[$lookupIndex])) {
            $lookup = $this->table->lookup($lookupIndex);
            $covered = [];

            foreach ($lookup['subtables'] as $subtable) {
                [$type, $offset] = $this->table->subtable($lookup['type'], $subtable, self::EXTENSION_TYPE);
                $format = $this->reader->uint16($offset);
                // A context of the third format states its first coverage offset behind its three counts and the coverage offsets of the backtracking glyphs.
                $coverage = $offset + (3 === $format && in_array($type, [self::CONTEXT_TYPE, self::CHAIN_CONTEXT_TYPE], true)
                    ? 6 + (self::CHAIN_CONTEXT_TYPE === $type ? 2 * $this->reader->uint16($offset + 2) : 0)
                    : 2);
                $covered += $this->coverages[$coverage] ??= CoverageTable::set($this->reader, $offset + $this->reader->uint16($coverage));
            }

            $this->covered[$lookupIndex] = $covered;
        }

        return $this->covered[$lookupIndex];
    }

    /**
     * Applies the lookup to the glyph at $index and returns how many glyphs of the input it consumed when it
     * adjusted something. Returns 0 when the lookup does not apply.
     */
    public function apply(GlyphRun $run, int $lookupIndex, int $index): int
    {
        if (isset($this->disabledLookups[$lookupIndex])) {
            return 0;
        }

        $lookup = $this->table->lookup($lookupIndex);

        foreach ($lookup['subtables'] as $subtable) {
            $consumed = $this->position($run, $lookup['type'], $subtable, $index);

            if ($consumed > 0) {
                return $consumed;
            }
        }

        return 0;
    }

    private function position(GlyphRun $run, int $type, int $subtable, int $index): int
    {
        return match ($type) {
            1 => $this->positionSingle($run, $subtable, $index),
            2 => $this->positionPair($run, $subtable, $index),
            7 => $this->positionInContext($run, $subtable, false, $index),
            8 => $this->positionInContext($run, $subtable, true, $index),
            9 => $this->position(
                $run,
                $this->reader->uint16($subtable + 2),
                $subtable + $this->reader->uint32($subtable + 4),
                $index
            ),
            default => 0,
        };
    }

    /**
     * Lookup type 1: every covered glyph gets the same adjustment, or the one at its coverage index.
     */
    private function positionSingle(GlyphRun $run, int $subtable, int $index): int
    {
        $reader = $this->reader;
        $coverageIndex = $this->table->coverageIndex($subtable + $reader->uint16($subtable + 2), $run->glyphAt($index));

        if ($coverageIndex === null) {
            return 0;
        }

        $format = $reader->uint16($subtable + 4);

        if ($reader->uint16($subtable) === 1) {
            $offset = $subtable + 6;
        } else {
            if ($coverageIndex >= $reader->uint16($subtable + 6)) {
                return 0;
            }

            $offset = $subtable + 8 + ($coverageIndex * self::valueLength($format));
        }

        [$placement, $advance] = $this->value($subtable, $offset, $format);

        $run->move($index, $placement, $advance);

        return 1;
    }

    /**
     * Lookup type 2: the adjustment of a pair depends on the two glyphs, either by explicit pairs or by
     * classes that both glyphs belong to. When the lookup also adjusts the second glyph, it continues behind
     * that glyph, so a pair never shares a glyph with the next one. Otherwise the second glyph can start
     * the next pair.
     */
    private function positionPair(GlyphRun $run, int $subtable, int $index): int
    {
        $reader = $this->reader;
        $second = $run->next($index);

        if ($second === null) {
            return 0;
        }

        $firstGlyph = $run->glyphAt($index);
        $coverageIndex = $this->table->coverageIndex($subtable + $reader->uint16($subtable + 2), $firstGlyph);

        if ($coverageIndex === null) {
            return 0;
        }

        $firstFormat = $reader->uint16($subtable + 4);
        $secondFormat = $reader->uint16($subtable + 6);

        if ($reader->uint16($subtable) === 1) {
            if ($coverageIndex >= $reader->uint16($subtable + 8)) {
                return 0;
            }

            $pairSetOffset = $reader->uint16($subtable + 10 + ($coverageIndex * 2));

            if ($pairSetOffset === 0) {
                return 0;
            }

            $values = $this->pairValues($subtable + $pairSetOffset, $firstFormat, $secondFormat)[$run->glyphAt($second)] ?? null;

            if ($values === null) {
                return 0;
            }
        } else {
            $firstClass = $this->table->classOf($subtable + $reader->uint16($subtable + 8), $firstGlyph);
            $secondClass = $this->table->classOf($subtable + $reader->uint16($subtable + 10), $run->glyphAt($second));
            $firstClassCount = $reader->uint16($subtable + 12);
            $secondClassCount = $reader->uint16($subtable + 14);

            if ($firstClass >= $firstClassCount || $secondClass >= $secondClassCount) {
                return 0;
            }

            $record = $subtable + 16 + (($firstClass * $secondClassCount + $secondClass) * (self::valueLength($firstFormat) + self::valueLength($secondFormat)));

            // The device tables of a record lie behind the subtable, wherever the record stands.
            $values = [
                ...$this->value($subtable, $record, $firstFormat),
                ...$this->value($subtable, $record + self::valueLength($firstFormat), $secondFormat),
            ];
        }

        $run->move($index, $values[0], $values[1]);
        $run->move($second, $values[2], $values[3]);

        return $secondFormat !== 0 ? $second - $index + 1 : 1;
    }

    /**
     * Lookup types 7 and 8: when the context of the glyph matches a rule, the rule's records apply other
     * lookups to the glyphs of the input. Returns the length of the matched input, which the lookup consumed,
     * whether or not a record adjusted anything.
     */
    private function positionInContext(GlyphRun $run, int $subtable, bool $chained, int $index): int
    {
        $match = $this->table->matchContext($subtable, $chained, $run, $index);

        if ($match === null) {
            return 0;
        }

        foreach ($match['records'] as $record) {
            $target = $match['targets'][$record['sequenceIndex']] ?? null;

            if ($target === null) {
                continue;
            }

            try {
                $nested = $this->table->lookup($record['lookupIndex']);
            } catch (InvalidFontException) {
                continue;
            }

            if (!$run->enterNestedLookup($nested)) {
                break;
            }

            $itemsBefore = $run->items;

            try {
                $this->apply($run, $record['lookupIndex'], $target);
            } catch (InvalidFontException) {
                // The broken lookup is dropped, the contextual one stays.
                $run->items = $itemsBefore;
                $this->disable($record['lookupIndex']);
            } finally {
                $run->leaveNestedLookup();
            }
        }

        return $match['end'] - $index;
    }

    /**
     * A value record holds one 16-bit field per bit that is set in its format, of which the horizontal
     * placement and the horizontal advance are read. Behind the four values come the offsets of the tables
     * that vary them: the horizontal ones add how much the location of an instance of a variable font moves
     * them, each rounded to whole font units as a shaper rounds it at the size of the em.
     *
     * @param int $base the table the offsets of the record count from, which is the subtable it lies in
     *
     * @return array{0:int,1:int} horizontal placement and horizontal advance
     */
    /**
     * The placement and the advance a value record names, for the first and for the second glyph of a pair.
     * Its device tables count from the table the record lies in: the subtable, or the pair set of a subtable
     * that lists its pairs.
     *
     * @return array{0:float, 1:float}
     */
    private function value(int $base, int $offset, int $format): array
    {
        $reader = $this->reader;
        $placement = 0.0;
        $advance = 0.0;
        $cursor = $offset;

        if (($format & 0x0001) !== 0) {
            $placement = (float) $reader->int16($cursor);
            $cursor += 2;
        }

        $cursor += ($format & 0x0002) !== 0 ? 2 : 0;

        if (($format & 0x0004) !== 0) {
            $advance = (float) $reader->int16($cursor);
            $cursor += 2;
        }

        $cursor += ($format & 0x0008) !== 0 ? 2 : 0;

        if (($format & 0x0010) !== 0) {
            $placement += $this->variation($base + $reader->uint16($cursor));
            $cursor += 2;
        }

        $cursor += ($format & 0x0020) !== 0 ? 2 : 0;

        if (($format & 0x0040) !== 0) {
            $advance += $this->variation($base + $reader->uint16($cursor));
        }

        return [$placement, $advance];
    }

    /**
     * How much the location of an instance moves a value through the device table at an offset, in font
     * units with fractions, which the size of the text scales; 0 for a table of another format, such as one
     * that hints at pixel sizes, which a text of a PDF does not ask for.
     */
    private function variation(int $device): float
    {
        // The three fields of a device table come first, and its format behind them: it tells whether the
        // two before it name a delta set or a range of pixel sizes.
        if ($this->positioningStore === null || $device === 0 || $this->reader->uint16($device + 4) !== 0x8000) {
            return 0.0;
        }

        // The variation index is the outer and the inner index of a delta set.
        return $this->positioningStore->shapingDelta($this->reader->uint16($device), $this->reader->uint16($device + 2));
    }

    /**
     * The length of a value record in bytes. A shaper counts the eight fields that are defined; bits above
     * them, which were used by other font formats, take no room.
     */
    private static function valueLength(int $format): int
    {
        return 2 * substr_count(decbin($format & 0xFF), '1');
    }

    /**
     * The pairs of one PairSet table, by second glyph. A set is read when a text first needs it.
     *
     * @return array<int, array{0:float,1:float,2:float,3:float}>
     */
    private function pairValues(int $pairSet, int $firstFormat, int $secondFormat): array
    {
        // The device tables of a set count from the set itself, not from the subtable around it.
        if (isset($this->pairValuesBySet[$pairSet])) {
            return $this->pairValuesBySet[$pairSet];
        }

        $reader = $this->reader;
        $pairCount = $reader->uint16($pairSet);
        $firstLength = self::valueLength($firstFormat);
        $secondLength = self::valueLength($secondFormat);
        $recordLength = 2 + $firstLength + $secondLength;

        $reader->assertRoom($pairSet + 2, $pairCount * $recordLength);

        $values = [];

        for ($pair = 0; $pair < $pairCount; $pair++) {
            $record = $pairSet + 2 + ($pair * $recordLength);

            $values[$reader->uint16($record)] = [
                ...$this->value($pairSet, $record + 2, $firstFormat),
                ...$this->value($pairSet, $record + 2 + $firstLength, $secondFormat),
            ];
        }

        return $this->pairValuesBySet[$pairSet] = $values;
    }
}
