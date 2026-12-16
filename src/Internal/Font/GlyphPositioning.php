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

    /** @var array<int, array<int, array{0:int,1:int,2:int,3:int}>> */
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
        private readonly OpenTypeLayoutTable $table
    ) {}

    public static function load(OpenTypeReader $fontReader): ?self
    {
        $table = OpenTypeLayoutTable::load($fontReader, 'GPOS');

        return $table === null ? null : new self($table->reader(), $table);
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

        [$placement, $advance] = $this->value($offset, $format);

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

            $values = [
                ...$this->value($record, $firstFormat),
                ...$this->value($record + self::valueLength($firstFormat), $secondFormat),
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
     * A value record holds one 16-bit field per bit that is set in its format, of which only the horizontal
     * placement and the horizontal advance are read.
     *
     * @return array{0:int,1:int} horizontal placement and horizontal advance
     */
    private function value(int $offset, int $format): array
    {
        $reader = $this->reader;
        $placement = 0;
        $advance = 0;
        $cursor = $offset;

        if (($format & 0x0001) !== 0) {
            $placement = $reader->int16($cursor);
            $cursor += 2;
        }

        if (($format & 0x0002) !== 0) {
            $cursor += 2;
        }

        if (($format & 0x0004) !== 0) {
            $advance = $reader->int16($cursor);
        }

        return [$placement, $advance];
    }

    private static function valueLength(int $format): int
    {
        return 2 * substr_count(decbin($format & 0xFFFF), '1');
    }

    /**
     * The pairs of one PairSet table, by second glyph. A set is read when a text first needs it.
     *
     * @return array<int, array{0:int,1:int,2:int,3:int}>
     */
    private function pairValues(int $pairSet, int $firstFormat, int $secondFormat): array
    {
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
                ...$this->value($record + 2, $firstFormat),
                ...$this->value($record + 2 + $firstLength, $secondFormat),
            ];
        }

        return $this->pairValuesBySet[$pairSet] = $values;
    }
}
