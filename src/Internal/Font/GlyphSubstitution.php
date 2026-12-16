<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\Exception\InvalidFontException;

use function in_array;

/**
 * Applies the lookups of a GSUB table, which replace glyphs with other glyphs: alternates, decompositions
 * and ligatures, directly or when a context matches.
 */
final class GlyphSubstitution
{
    /** The lookup type of the extension, which points at the subtable of another type. */
    private const int EXTENSION_TYPE = 7;
    private const int CONTEXT_TYPE = 5;
    private const int CHAIN_CONTEXT_TYPE = 6;

    /** @var array<int, true> */
    private array $disabledLookups = [];
    /** @var array<int, array<int, true>> the glyphs a coverage table holds, by its offset */
    private array $coverages = [];
    /** @var array<int, array<int, true>> the glyphs a lookup starts with, by its index */
    private array $covered = [];
    /** @var array<int, array<int, array<int, int>>> the ligatures of one ligature set by the glyph behind their first one, −1 for those that name none, each by its place in the set */
    private array $ligaturesByComponent = [];

    private function __construct(
        private readonly OpenTypeReader $reader,
        private readonly OpenTypeLayoutTable $table
    ) {}

    public static function load(OpenTypeReader $fontReader, ?VariationLocation $location = null, ?EvaluatedVariationStore $conditionStore = null): ?self
    {
        $table = OpenTypeLayoutTable::load($fontReader, 'GSUB', $location, $conditionStore);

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
     * substituted something. Returns 0 when the lookup does not apply.
     */
    public function apply(GlyphRun $run, int $lookupIndex, int $index): int
    {
        if (isset($this->disabledLookups[$lookupIndex])) {
            return 0;
        }

        $lookup = $this->table->lookup($lookupIndex);

        foreach ($lookup['subtables'] as $subtable) {
            $consumed = $this->substitute($run, $lookup['type'], $subtable, $index);

            if ($consumed > 0) {
                return $consumed;
            }
        }

        return 0;
    }

    private function substitute(GlyphRun $run, int $type, int $subtable, int $index): int
    {
        return match ($type) {
            1 => $this->substituteSingle($run, $subtable, $index),
            2 => $this->substituteMultiple($run, $subtable, $index),
            3 => $this->substituteAlternate($run, $subtable, $index),
            4 => $this->substituteLigature($run, $subtable, $index),
            5 => $this->substituteInContext($run, $subtable, false, $index),
            6 => $this->substituteInContext($run, $subtable, true, $index),
            7 => $this->substitute(
                $run,
                $this->reader->uint16($subtable + 2),
                $subtable + $this->reader->uint32($subtable + 4),
                $index
            ),
            8 => $this->substituteReverseChain($run, $subtable, $index),
            default => 0,
        };
    }

    /**
     * Lookup type 1: one glyph becomes another, by a constant delta or by its coverage index.
     */
    private function substituteSingle(GlyphRun $run, int $subtable, int $index): int
    {
        $reader = $this->reader;
        $glyph = $run->glyphAt($index);
        $coverageIndex = $this->table->coverageIndex($subtable + $reader->uint16($subtable + 2), $glyph);

        if ($coverageIndex === null) {
            return 0;
        }

        if ($reader->uint16($subtable) === 1) {
            $substitute = ($glyph + $reader->int16($subtable + 4)) & 0xFFFF;
        } else {
            if ($coverageIndex >= $reader->uint16($subtable + 4)) {
                return 0;
            }

            $substitute = $reader->uint16($subtable + 6 + ($coverageIndex * 2));
        }

        if (!$run->isKnownGlyph($substitute)) {
            return 0;
        }

        $run->replace($index, $substitute);

        return 1;
    }

    /**
     * Lookup type 2: one glyph becomes a sequence of glyphs, all of which the lookup consumed. The code
     * points stay with the first of them.
     */
    private function substituteMultiple(GlyphRun $run, int $subtable, int $index): int
    {
        $reader = $this->reader;
        $coverageIndex = $this->table->coverageIndex($subtable + $reader->uint16($subtable + 2), $run->glyphAt($index));

        if ($coverageIndex === null || $coverageIndex >= $reader->uint16($subtable + 4)) {
            return 0;
        }

        $sequenceOffset = $reader->uint16($subtable + 6 + ($coverageIndex * 2));

        if ($sequenceOffset === 0) {
            return 0;
        }

        $sequence = $subtable + $sequenceOffset;
        $glyphCount = $reader->uint16($sequence);

        if ($glyphCount === 0) {
            return 0;
        }

        $reader->assertRoom($sequence + 2, $glyphCount * 2);

        $sequenceGlyphs = [];

        for ($position = 0; $position < $glyphCount; $position++) {
            $glyph = $reader->uint16($sequence + 2 + ($position * 2));

            if (!$run->isKnownGlyph($glyph)) {
                return 0;
            }

            $sequenceGlyphs[] = $glyph;
        }

        $replacement = [];

        foreach ($sequenceGlyphs as $position => $glyph) {
            $replacement[] = $run->derivedItem($index, $glyph, $position === 0 ? $run->items[$index]['codePoints'] : []);
        }

        array_splice($run->items, $index, 1, $replacement);

        return count($replacement);
    }

    /**
     * Lookup type 3: one glyph becomes the first of its alternates.
     */
    private function substituteAlternate(GlyphRun $run, int $subtable, int $index): int
    {
        $reader = $this->reader;
        $coverageIndex = $this->table->coverageIndex($subtable + $reader->uint16($subtable + 2), $run->glyphAt($index));

        if ($coverageIndex === null || $coverageIndex >= $reader->uint16($subtable + 4)) {
            return 0;
        }

        $alternateSetOffset = $reader->uint16($subtable + 6 + ($coverageIndex * 2));

        if ($alternateSetOffset === 0 || $reader->uint16($subtable + $alternateSetOffset) === 0) {
            return 0;
        }

        $alternate = $reader->uint16($subtable + $alternateSetOffset + 2);

        if (!$run->isKnownGlyph($alternate)) {
            return 0;
        }

        $run->replace($index, $alternate);

        return 1;
    }

    /**
     * Lookup type 4: a sequence of glyphs becomes one ligature glyph and the ligature stands for all of their
     * code points. The components must follow one another directly; glyphs that the lookup ignores, such as
     * marks with the IgnoreMarks flag, do not count and stay in the run after the ligature.
     */
    private function substituteLigature(GlyphRun $run, int $subtable, int $index): int
    {
        $reader = $this->reader;
        $coverageIndex = $this->table->coverageIndex($subtable + $reader->uint16($subtable + 2), $run->glyphAt($index));

        if ($coverageIndex === null || $coverageIndex >= $reader->uint16($subtable + 4)) {
            return 0;
        }

        $ligatureSetOffset = $reader->uint16($subtable + 6 + ($coverageIndex * 2));

        if ($ligatureSetOffset === 0) {
            return 0;
        }

        // Every ligature of the set goes on with a glyph behind the first one; only those that go on with
        // the glyph behind this one are read.
        $second = $run->next($index);

        if ($second === null) {
            return 0;
        }

        foreach ($this->ligaturesAfter($subtable + $ligatureSetOffset, $run->glyphAt($second)) as $ligature) {
            $ligatureGlyph = $reader->uint16($ligature);
            $componentCount = $reader->uint16($ligature + 2);

            if (!$run->isKnownGlyph($ligatureGlyph) || $componentCount === 0) {
                continue;
            }

            $reader->assertRoom($ligature + 4, ($componentCount - 1) * 2);

            $cursor = $index;
            $components = [];
            $matches = true;

            for ($component = 1; $component < $componentCount; $component++) {
                $cursor = $run->next($cursor);

                if ($cursor === null
                    || $run->glyphAt($cursor) !== $reader->uint16($ligature + 2 + ($component * 2))
                ) {
                    $matches = false;

                    break;
                }

                $components[] = $cursor;
            }

            if (!$matches) {
                continue;
            }

            $codePoints = $run->items[$index]['codePoints'];

            foreach ($components as $cursor) {
                array_push($codePoints, ...$run->items[$cursor]['codePoints']);
            }

            $run->replace($index, $ligatureGlyph, $codePoints);

            for ($component = count($components) - 1; $component >= 0; $component--) {
                array_splice($run->items, $components[$component], 1);
            }

            return 1;
        }

        return 0;
    }

    /**
     * The ligatures of a ligature set that go on with a given glyph behind their first one, in the order of
     * the table. A ligature that names no glyph behind its first one goes with any.
     *
     * @return array<int, int> the offsets of the ligatures, by their place in the set
     */
    private function ligaturesAfter(int $ligatureSet, int $second): array
    {
        if (!isset($this->ligaturesByComponent[$ligatureSet])) {
            $reader = $this->reader;
            $ligatureCount = $reader->uint16($ligatureSet);

            $reader->assertRoom($ligatureSet + 2, $ligatureCount * 2);

            $index = [];

            for ($position = 0; $position < $ligatureCount; $position++) {
                $ligature = $ligatureSet + $reader->uint16($ligatureSet + 2 + ($position * 2));
                $componentCount = $reader->uint16($ligature + 2);
                // The place in the table tells ligatures that go with any apart from those that go on with a glyph.
                $index[$componentCount > 1 ? $reader->uint16($ligature + 4) : -1][$position] = $ligature;
            }

            $this->ligaturesByComponent[$ligatureSet] = $index;
        }

        $index = $this->ligaturesByComponent[$ligatureSet];
        $behind = $index[$second] ?? [];

        if (!isset($index[-1])) {
            return $behind;
        }

        // Both lists are in the order of the table, which the places keep when they come together.
        $candidates = $index[-1] + $behind;

        ksort($candidates);

        return $candidates;
    }

    /**
     * Lookup types 5 and 6: when the context of the glyph matches a rule, the rule's records apply other
     * lookups to the glyphs of the input. Returns the length of the matched input, which the lookup consumed,
     * whether or not a record substituted anything.
     */
    private function substituteInContext(GlyphRun $run, int $subtable, bool $chained, int $index): int
    {
        $match = $this->table->matchContext($subtable, $chained, $run, $index);

        if ($match === null) {
            return 0;
        }

        $positions = $match['targets'];
        $end = $match['end'];

        foreach ($match['records'] as $record) {
            $position = $record['sequenceIndex'];
            $target = $positions[$position] ?? null;

            // A record behind the input, or at an input glyph that an earlier record removed, has nothing to do.
            if ($target === null || $target >= $run->count()) {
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

            $countBefore = $run->count();
            $itemsBefore = $run->items;

            try {
                $applied = $this->apply($run, $record['lookupIndex'], $target) > 0;
            } catch (InvalidFontException) {
                // The broken lookup is dropped, the contextual one stays with what the earlier records did.
                $run->items = $itemsBefore;
                $applied = false;
                $this->disable($record['lookupIndex']);
            } finally {
                $run->leaveNestedLookup();
            }

            if (!$applied) {
                continue;
            }

            $delta = $run->count() - $countBefore;

            if ($delta === 0) {
                continue;
            }

            // A record that substituted changed the length of the run behind the target. New glyphs are taken
            // to follow the target directly, removed glyphs to be the input glyphs right behind the target.
            $end += $delta;

            if ($end < $target) {
                $delta += $target - $end;
                $end = $target;
            }

            $positions = self::shiftPositions($positions, $position, $delta);
        }

        return $end - $index;
    }

    /**
     * The run positions of the input glyphs after the one at $position moved by $delta: glyphs were added
     * behind it or the input glyphs right behind it are gone.
     *
     * @param list<int> $positions
     *
     * @return list<int>
     */
    private static function shiftPositions(array $positions, int $position, int $delta): array
    {
        $next = $position + 1;

        if ($delta > 0) {
            $added = [];

            for ($step = 1; $step <= $delta; $step++) {
                $added[] = $positions[$position] + $step;
            }

            array_splice($positions, $next, 0, $added);
            $next += $delta;
        } else {
            array_splice($positions, $next, min(-$delta, count($positions) - $next));
        }

        for ($after = $next; $after < count($positions); $after++) {
            $positions[$after] += $delta;
        }

        return array_values($positions);
    }

    /**
     * Lookup type 8: one glyph becomes another when the glyphs before and after it are covered.
     */
    private function substituteReverseChain(GlyphRun $run, int $subtable, int $index): int
    {
        $reader = $this->reader;
        $coverageIndex = $this->table->coverageIndex($subtable + $reader->uint16($subtable + 2), $run->glyphAt($index));

        if ($coverageIndex === null) {
            return 0;
        }

        $backtrackCount = $reader->uint16($subtable + 4);
        $cursor = $subtable + 6 + ($backtrackCount * 2);
        $lookaheadCount = $reader->uint16($cursor);
        $cursor = $cursor + 2 + ($lookaheadCount * 2);

        if ($coverageIndex >= $reader->uint16($cursor)) {
            return 0;
        }

        $position = $index;

        for ($backtrack = 0; $backtrack < $backtrackCount; $backtrack++) {
            $position = $run->previous($position);

            if ($position === null
                || $this->table->coverageIndex($subtable + $reader->uint16($subtable + 6 + ($backtrack * 2)), $run->glyphAt($position)) === null
            ) {
                return 0;
            }
        }

        $position = $index;

        for ($lookahead = 0; $lookahead < $lookaheadCount; $lookahead++) {
            $position = $run->next($position);

            if ($position === null
                || $this->table->coverageIndex($subtable + $reader->uint16($subtable + 6 + ($backtrackCount * 2) + 2 + ($lookahead * 2)), $run->glyphAt($position)) === null
            ) {
                return 0;
            }
        }

        $substitute = $reader->uint16($cursor + 2 + ($coverageIndex * 2));

        if (!$run->isKnownGlyph($substitute)) {
            return 0;
        }

        $run->replace($index, $substitute);

        return 1;
    }
}
