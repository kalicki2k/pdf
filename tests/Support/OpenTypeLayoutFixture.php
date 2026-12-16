<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Support;

use RuntimeException;

/**
 * Builds OpenType layout tables for the fonts of {@see TrueTypeFixture}: the subtables of GSUB and GPOS,
 * GDEF and the legacy `kern` table. Offsets are computed here as the specification defines them, so a test
 * states a font's behaviour in terms of lookups and checks what the generator reads from the bytes.
 */
final class OpenTypeLayoutFixture
{
    private function __construct() {}

    /**
     * Coverage format 1.
     *
     * @param list<int> $glyphs
     */
    public static function coverage(array $glyphs): string
    {
        sort($glyphs);

        return pack('n2', 1, count($glyphs)) . self::uint16s($glyphs);
    }

    /**
     * Coverage format 2.
     *
     * @param list<array{0:int,1:int}> $ranges
     */
    public static function rangeCoverage(array $ranges): string
    {
        $records = '';
        $nextIndex = 0;

        foreach ($ranges as [$start, $end]) {
            $records .= pack('n3', $start, $end, $nextIndex);
            $nextIndex += $end - $start + 1;
        }

        return pack('n2', 2, count($ranges)) . $records;
    }

    /**
     * Class definition format 1: one class per glyph from the first to the last that is listed, so glyphs
     * in between that are not listed get class 0.
     *
     * @param array<int, int> $classesByGlyph
     */
    public static function classDefinition(array $classesByGlyph): string
    {
        if ($classesByGlyph === []) {
            throw new RuntimeException('A class definition needs at least one glyph.');
        }

        ksort($classesByGlyph);
        $first = array_key_first($classesByGlyph);
        $last = array_key_last($classesByGlyph);
        $classes = [];

        for ($glyph = $first; $glyph <= $last; $glyph++) {
            $classes[] = $classesByGlyph[$glyph] ?? 0;
        }

        return pack('n3', 1, $first, count($classes)) . self::uint16s($classes);
    }

    /**
     * Class definition format 2.
     *
     * @param list<array{0:int,1:int,2:int}> $ranges start, end and class
     */
    public static function rangeClassDefinition(array $ranges): string
    {
        $records = '';

        foreach ($ranges as $range) {
            $records .= pack('n3', ...$range);
        }

        return pack('n2', 2, count($ranges)) . $records;
    }

    /**
     * Single substitution, format 1: every covered glyph moves by the same delta.
     */
    public static function singleByDelta(string $coverage, int $delta): string
    {
        return substr_replace(pack('n3', 1, 0, $delta) . $coverage, pack('n', 6), 2, 2);
    }

    /**
     * Single substitution, format 2: the substitute is chosen by coverage index.
     *
     * @param list<int> $substitutes
     */
    public static function singleByCoverageIndex(string $coverage, array $substitutes): string
    {
        $header = pack('n3', 2, 0, count($substitutes)) . self::uint16s($substitutes);

        return substr_replace($header . $coverage, pack('n', strlen($header)), 2, 2);
    }

    /**
     * Multiple substitution: the sequence is chosen by coverage index.
     *
     * @param list<list<int>> $sequences
     */
    public static function multiple(string $coverage, array $sequences): string
    {
        return self::indexedSubtable(
            pack('n', 1),
            $coverage,
            array_map(
                static fn (array $sequence): string => pack('n', count($sequence)) . self::uint16s($sequence),
                $sequences
            )
        );
    }

    /**
     * Alternate substitution: one set of alternates per covered glyph.
     *
     * @param list<list<int>> $sets
     */
    public static function alternate(string $coverage, array $sets): string
    {
        return self::indexedSubtable(
            pack('n', 1),
            $coverage,
            array_map(
                static fn (array $set): string => pack('n', count($set)) . self::uint16s($set),
                $sets
            )
        );
    }

    /**
     * Ligature substitution. The ligatures of a set are tried in the order they are given.
     *
     * @param list<list<array{0:int,1:list<int>}>> $sets per covered glyph: ligature glyph and the glyphs that follow the first
     */
    public static function ligatures(string $coverage, array $sets): string
    {
        return self::indexedSubtable(
            pack('n', 1),
            $coverage,
            array_map(
                static fn (array $ligatures): string => self::offsetTable(
                    array_map(
                        static fn (array $ligature): string => pack('n2', $ligature[0], count($ligature[1]) + 1)
                            . self::uint16s($ligature[1]),
                        $ligatures
                    )
                ),
                $sets
            )
        );
    }

    /**
     * Reverse chaining single substitution, the only format: the substitute is chosen by coverage index.
     *
     * @param list<string> $backtrackCoverages
     * @param list<string> $lookAheadCoverages
     * @param list<int> $substitutes
     */
    public static function reverseChain(
        string $coverage,
        array $backtrackCoverages,
        array $lookAheadCoverages,
        array $substitutes
    ): string {
        $backtrackCount = count($backtrackCoverages);
        $lookAheadCount = count($lookAheadCoverages);
        $headerSize = 2 + 2 + 2 + ($backtrackCount * 2) + 2 + ($lookAheadCount * 2) + 2 + (2 * count($substitutes));

        $table = pack('n2', 1, $headerSize);
        $table .= pack('n', $backtrackCount) . str_repeat("\0", $backtrackCount * 2);
        $table .= pack('n', $lookAheadCount) . str_repeat("\0", $lookAheadCount * 2);
        $table .= pack('n', count($substitutes)) . self::uint16s($substitutes);

        $cursor = $headerSize + strlen($coverage);

        foreach ($backtrackCoverages as $index => $block) {
            $table = substr_replace($table, pack('n', $cursor), 6 + ($index * 2), 2);
            $cursor += strlen($block);
        }

        foreach ($lookAheadCoverages as $index => $block) {
            $table = substr_replace($table, pack('n', $cursor), 8 + ($backtrackCount * 2) + ($index * 2), 2);
            $cursor += strlen($block);
        }

        return $table . $coverage . implode('', $backtrackCoverages) . implode('', $lookAheadCoverages);
    }

    /**
     * Extension subtable of GSUB (lookup type 7) and GPOS (lookup type 9): it only points at the subtable
     * of the real lookup type.
     */
    public static function extension(int $lookupType, string $subtable): string
    {
        return pack('n2', 1, $lookupType) . pack('N', 8) . $subtable;
    }

    /**
     * Single positioning, format 1: one adjustment for every covered glyph.
     *
     * @param list<int> $values in the order of the format bits: horizontal placement, vertical placement, horizontal advance, vertical advance
     */
    public static function singlePosition(string $coverage, int $format, array $values): string
    {
        $header = pack('n3', 1, 0, $format) . self::uint16s($values);

        return substr_replace($header . $coverage, pack('n', strlen($header)), 2, 2);
    }

    /**
     * Single positioning, format 2: one adjustment per covered glyph.
     *
     * @param list<list<int>> $valuesByGlyph in the order of the format bits
     */
    public static function singlePositionByGlyph(string $coverage, int $format, array $valuesByGlyph): string
    {
        $header = pack('n3', 2, 0, $format) . pack('n', count($valuesByGlyph));

        foreach ($valuesByGlyph as $values) {
            $header .= self::uint16s($values);
        }

        return substr_replace($header . $coverage, pack('n', strlen($header)), 2, 2);
    }

    /**
     * Pair positioning, format 1: for every covered first glyph, its PairSet lists the pairs right after
     * its count, ordered by the second glyph.
     *
     * @param list<list<array{0:int,1:list<int>,2:list<int>}>> $pairSets one list of pairs per covered glyph: second glyph, values of the first glyph and values of the second glyph in the order of the format bits
     */
    public static function pairPosition(string $coverage, int $firstFormat, int $secondFormat, array $pairSets): string
    {
        $blocks = array_map(
            static fn (array $pairs): string => pack('n', count($pairs)) . implode('', array_map(
                static fn (array $pair): string => pack('n', $pair[0])
                    . self::uint16s($pair[1])
                    . self::uint16s($pair[2]),
                $pairs
            )),
            $pairSets
        );

        return self::indexedSubtable(pack('n', 1), $coverage, $blocks, pack('n2', $firstFormat, $secondFormat));
    }

    /**
     * Pair positioning, format 2: one record per combination of a first and a second glyph class.
     *
     * @param list<array{0:int,1:int,2:list<int>,3:list<int>}> $values first class, second class, values of the first glyph and values of the second glyph; combinations that are not listed are zero
     */
    public static function pairPositionByClasses(
        string $coverage,
        int $firstFormat,
        int $secondFormat,
        int $firstClassCount,
        int $secondClassCount,
        string $firstClasses,
        string $secondClasses,
        array $values
    ): string {
        $valueCount = substr_count(decbin($firstFormat & 0xFF), '1') + substr_count(decbin($secondFormat & 0xFF), '1');
        $zeros = str_repeat("\0", 2 * $valueCount);
        $records = [];

        for ($firstClass = 0; $firstClass < $firstClassCount; $firstClass++) {
            for ($secondClass = 0; $secondClass < $secondClassCount; $secondClass++) {
                $records[$firstClass][$secondClass] = $zeros;
            }
        }

        foreach ($values as [$firstClass, $secondClass, $firstValues, $secondValues]) {
            $records[$firstClass][$secondClass] = self::uint16s($firstValues) . self::uint16s($secondValues);
        }

        $headerSize = 16;
        $table = pack('n8', 2, 0, $firstFormat, $secondFormat, 0, 0, $firstClassCount, $secondClassCount);

        $recordsLength = 0;

        foreach (array_merge($records) as $record) {
            $table .= implode('', $record);
            $recordsLength += strlen(implode('', $record));
        }

        // The coverage and the class definitions follow the header and the records.
        $cursor = $headerSize + $recordsLength;

        foreach ([2 => $coverage, 8 => $firstClasses, 10 => $secondClasses] as $position => $block) {
            $table = substr_replace($table, pack('n', $cursor), $position, 2);
            $cursor += strlen($block);
        }

        return $table . $coverage . $firstClasses . $secondClasses;
    }

    /**
     * Pair positioning, format 1, whose values move the advance of the first glyph and name the variation
     * index that moves it further: for every covered first glyph its pairs of a second glyph, the advance and
     * the outer and the inner index of a delta set. The tables of the indexes stand behind the pairs of their
     * set, which their offsets count from.
     *
     * @param list<list<array{0:int, 1:int, 2:null|array{0:int, 1:int}}>> $pairSets
     */
    public static function pairsWithVariationIndexes(string $coverage, array $pairSets): string
    {
        $blocks = [];

        foreach ($pairSets as $pairs) {
            $block = pack('n', count($pairs));
            $offset = 2 + (6 * count($pairs));

            foreach ($pairs as [$second, $advance, $index]) {
                $block .= pack('n3', $second, $advance, $index === null ? 0 : $offset);
                $offset += strlen(VariableFontFixture::variationIndex(0, 0));
            }

            foreach ($pairs as [, , $index]) {
                if ($index !== null) {
                    $block .= VariableFontFixture::variationIndex(...$index);
                }
            }

            $blocks[] = $block;
        }

        return self::indexedSubtable(pack('n', 1), $coverage, $blocks, pack('n2', 0x0044, 0x0000));
    }

    /**
     * Pair positioning, format 2, whose values move the advance of the first glyph and name the variation
     * index that moves it further. The tables of the indexes stand at the end of the subtable, behind its
     * coverage and class definitions.
     *
     * @param list<array{0:int, 1:int, 2:int, 3:null|array{0:int, 1:int}}> $values first class, second class, advance and the variation index
     */
    public static function pairsByClassesWithVariationIndexes(
        string $coverage,
        int $firstClassCount,
        int $secondClassCount,
        string $firstClasses,
        string $secondClasses,
        array $values
    ): string {
        $records = [];

        for ($firstClass = 0; $firstClass < $firstClassCount; $firstClass++) {
            for ($secondClass = 0; $secondClass < $secondClassCount; $secondClass++) {
                $records[$firstClass][$secondClass] = [0, null];
            }
        }

        foreach ($values as [$firstClass, $secondClass, $advance, $index]) {
            $records[$firstClass][$secondClass] = [$advance, $index];
        }

        $recordsLength = 4 * $firstClassCount * $secondClassCount;
        $offset = 16 + $recordsLength + strlen($coverage) + strlen($firstClasses) + strlen($secondClasses);
        $table = pack('n8', 2, 0, 0x0044, 0x0000, 0, 0, $firstClassCount, $secondClassCount);
        $indexes = '';

        foreach ($records as $row) {
            foreach ($row as [$advance, $index]) {
                $table .= pack('n2', $advance, $index === null ? 0 : $offset);

                if ($index !== null) {
                    $indexes .= VariableFontFixture::variationIndex(...$index);
                    $offset += strlen(VariableFontFixture::variationIndex(0, 0));
                }
            }
        }

        $cursor = 16 + $recordsLength;

        foreach ([2 => $coverage, 8 => $firstClasses, 10 => $secondClasses] as $position => $block) {
            $table = substr_replace($table, pack('n', $cursor), $position, 2);
            $cursor += strlen($block);
        }

        return $table . $coverage . $firstClasses . $secondClasses . $indexes;
    }

    /**
     * Single positioning, format 1, whose values move the advance and name the variation index that moves it
     * further; without an index only the advance moves. The table of the index stands behind the coverage.
     *
     * @param null|array{0:int, 1:int} $index the outer and the inner index of a delta set
     */
    public static function singlePositionWithVariationIndex(string $coverage, int $advance, ?array $index): string
    {
        if ($index === null) {
            return self::singlePosition($coverage, 0x0004, [$advance]);
        }

        $header = pack('n3', 1, 0, 0x0044) . pack('n2', $advance, 10 + strlen($coverage));

        return substr_replace($header . $coverage . VariableFontFixture::variationIndex(...$index), pack('n', strlen($header)), 2, 2);
    }

    /**
     * The legacy `kern` table, version 0, with one horizontal subtable of format 2: a value per combination
     * of a left glyph class and a right glyph class. The class tables hold the byte offsets that the
     * subtable is read by: a left glyph names where its row begins, a right glyph where its column begins
     * within the row.
     *
     * @param list<int> $leftClasses one class per glyph from the first one
     * @param list<int> $rightClasses one class per glyph from the first one
     * @param int $rightClassCount the columns of every row
     * @param list<int> $adjustments by left class, then right class
     */
    public static function legacyKernByClasses(
        int $firstLeftGlyph,
        array $leftClasses,
        int $firstRightGlyph,
        array $rightClasses,
        int $rightClassCount,
        array $adjustments
    ): string {
        if ($leftClasses === [] || $rightClasses === []) {
            throw new RuntimeException('A kerning subtable of format 2 needs two class tables.');
        }

        $rowWidth = 2 * $rightClassCount;
        $leftTableLength = 4 + (2 * count($leftClasses));
        $arrayOffset = 14 + $leftTableLength + 4 + (2 * count($rightClasses));

        $leftTable = pack('n2', $firstLeftGlyph, count($leftClasses));
        $rightTable = pack('n2', $firstRightGlyph, count($rightClasses));

        foreach ($leftClasses as $class) {
            $leftTable .= pack('n', $arrayOffset + ($class * $rowWidth));
        }

        foreach ($rightClasses as $class) {
            $rightTable .= pack('n', $class * 2);
        }

        $subtable = pack('n3', 0, 14 + strlen($leftTable) + strlen($rightTable) + (2 * count($adjustments)), 0x0201);
        $subtable .= pack('n4', $rowWidth, 14, 14 + $leftTableLength, $arrayOffset);

        return pack('n2', 0, 1) . $subtable . $leftTable . $rightTable . self::uint16s($adjustments);
    }

    /**
     * A contextual rule for {@see contextual}.
     *
     * @param list<int|string> $backtrack
     * @param list<int|string> $input every input glyph including the first
     * @param list<int|string> $lookahead
     * @param list<array{0:int,1:int}> $records sequence index and lookup index
     *
     * @return array{backtrack:list<int|string>, input:list<int|string>, lookahead:list<int|string>, records:list<array{0:int,1:int}>}
     */
    public static function rule(array $backtrack, array $input, array $lookahead, array $records): array
    {
        return ['backtrack' => $backtrack, 'input' => $input, 'lookahead' => $lookahead, 'records' => $records];
    }

    /**
     * Contextual subtables of GSUB (lookup types 5 and 6) and GPOS (lookup types 7 and 8) in all three
     * formats. The sequences of a rule hold glyph ids in format 1, classes in format 2 and coverage tables
     * in format 3. A record is a sequence index with the lookup that it applies there. Format 3 holds one
     * rule per subtable.
     *
     * @param null|string $coverage of formats 1 and 2: the glyphs that a rule can start with; format 3 carries its own
     * @param list<array{backtrack:list<int|string>, input:list<int|string>, lookahead:list<int|string>, records:list<array{0:int,1:int}>}> $rules
     * @param array{backtrack?:string, input?:string, lookahead?:string} $classDefinitions of format 2
     */
    public static function contextual(bool $chained, int $format, ?string $coverage, array $rules, array $classDefinitions = []): string
    {
        if ($format === 3) {
            $rule = $rules[0];
            $sets = $chained
                ? [$rule['backtrack'], $rule['input'], $rule['lookahead']]
                : [$rule['input']];
            // The coverages follow the header. The simple form counts its glyphs and its records in the header,
            // the chained form counts every sequence before its coverage offsets and its records after them.
            $recordBlock = self::records($rule['records']);

            if ($chained) {
                $headerSize = 2 + strlen($recordBlock);

                foreach ($sets as $set) {
                    $headerSize += 2 + (2 * count($set));
                }

                $table = pack('n', 3);
            } else {
                $recordBlock = substr($recordBlock, 2);
                $headerSize = 6 + (2 * count($rule['input'])) + strlen($recordBlock);
                $table = pack('n3', 3, count($rule['input']), count($rule['records']));
            }

            $body = '';
            $cursor = $headerSize;

            foreach ($sets as $set) {
                if ($chained) {
                    $table .= pack('n', count($set));
                }

                foreach ($set as $block) {
                    $block = (string) $block;
                    $table .= pack('n', $cursor);
                    $body .= $block;
                    $cursor += strlen($block);
                }
            }

            return $table . $recordBlock . $body;
        }

        if ($coverage === null) {
            throw new RuntimeException('Contextual formats 1 and 2 need a coverage table.');
        }

        $bodiesByFirst = [];

        foreach ($rules as $rule) {
            $bodiesByFirst[$rule['input'][0]][] = self::contextRule($chained, $rule);
        }

        $highestFirstClass = -1;

        foreach (array_keys($bodiesByFirst) as $first) {
            $highestFirstClass = max($highestFirstClass, (int) $first);
        }

        $firsts = $format === 1 ? self::coveredGlyphs($coverage) : range(0, $highestFirstClass);

        if ($format === 1 || $firsts === []) {
            $headerSize = 2 + 2 + 2 + (count($firsts) * 2);
            $coverageOffsetPosition = 2;
            $classOffsetPositions = [];
        } elseif ($chained) {
            $headerSize = 2 + 2 + 6 + 2 + (count($firsts) * 2);
            $coverageOffsetPosition = 2;
            $classOffsetPositions = [4 => 'backtrack', 6 => 'input', 8 => 'lookahead'];
        } else {
            $headerSize = 2 + 2 + 2 + 2 + (count($firsts) * 2);
            $coverageOffsetPosition = 2;
            $classOffsetPositions = [4 => 'input'];
        }

        $table = str_repeat("\0", $headerSize);
        $table = substr_replace($table, pack('n', $format), 0, 2);
        $table = substr_replace($table, pack('n', count($firsts)), $headerSize - 2 - (count($firsts) * 2), 2);
        $ruleSetOffsetPosition = $headerSize - (count($firsts) * 2);
        $cursor = $headerSize;
        $table = substr_replace($table . $coverage, pack('n', $cursor), $coverageOffsetPosition, 2);
        $cursor += strlen($coverage);

        foreach ($classOffsetPositions as $position => $name) {
            $definition = $classDefinitions[$name] ?? throw new RuntimeException(sprintf('Format 2 needs a "%s" class definition.', $name));
            $table = substr_replace($table . $definition, pack('n', $cursor), $position, 2);
            $cursor += strlen($definition);
        }

        foreach ($firsts as $index => $first) {
            $ruleSet = self::offsetTable($bodiesByFirst[$first] ?? []);

            if ($ruleSet === '') {
                continue;
            }

            $table = substr_replace($table . $ruleSet, pack('n', $cursor), $ruleSetOffsetPosition + ($index * 2), 2);
            $cursor += strlen($ruleSet);
        }

        return $table;
    }

    /**
     * Format 1: a uint16 count, then one offset per body that is relative to the start of this table.
     * An empty list of bodies is a table with no rule set at all.
     *
     * @param list<string> $bodies
     */
    private static function offsetTable(array $bodies): string
    {
        if ($bodies === []) {
            return '';
        }

        $table = pack('n', count($bodies)) . str_repeat("\0", count($bodies) * 2);
        $offset = strlen($table);

        foreach ($bodies as $index => $body) {
            $table = substr_replace($table, pack('n', $offset), 2 + ($index * 2), 2);
            $table .= $body;
            $offset += strlen($body);
        }

        return $table;
    }

    /**
     * The rule of a contextual subtable. The simple rule counts its input and its records first, the chained
     * rule counts every sequence and keeps the count of its records behind the look-ahead sequence.
     *
     * @param array{backtrack:list<int|string>, input:list<int|string>, lookahead:list<int|string>, records:list<array{0:int,1:int}>} $rule
     */
    private static function contextRule(bool $chained, array $rule): string
    {
        $behindFirst = self::uint16s(self::ids(array_slice($rule['input'], 1)));

        if (!$chained) {
            return pack('n2', count($rule['input']), count($rule['records'])) . $behindFirst . self::recordBody($rule['records']);
        }

        $body = pack('n', count($rule['backtrack'])) . self::uint16s(self::ids($rule['backtrack']));
        $body .= pack('n', count($rule['input'])) . $behindFirst;
        $body .= pack('n', count($rule['lookahead'])) . self::uint16s(self::ids($rule['lookahead']));

        return $body . self::records($rule['records']);
    }

    /**
     * @param list<array{0:int,1:int}> $records
     */
    private static function records(array $records): string
    {
        return pack('n', count($records)) . self::recordBody($records);
    }

    /**
     * @param list<array{0:int,1:int}> $records
     */
    private static function recordBody(array $records): string
    {
        $table = '';

        foreach ($records as [$sequenceIndex, $lookupIndex]) {
            $table .= pack('n2', $sequenceIndex, $lookupIndex);
        }

        return $table;
    }

    /**
     * A subtable of the shape format, coverage offset, more fields, count, block offsets, coverage, blocks.
     * The offsets are relative to the start of the subtable, one block per covered glyph.
     *
     * @param list<string> $blocks
     */
    private static function indexedSubtable(string $format, string $coverage, array $blocks, string $fields = ''): string
    {
        $coverageOffset = strlen($format) + 2 + strlen($fields) + 2 + (count($blocks) * 2);
        $offset = $coverageOffset + strlen($coverage);
        $table = $format . pack('n', $coverageOffset) . $fields . pack('n', count($blocks));
        $body = '';

        foreach ($blocks as $block) {
            $table .= pack('n', $offset);
            $body .= $block;
            $offset += strlen($block);
        }

        return $table . $coverage . $body;
    }

    /**
     * A GSUB or GPOS table with the scripts of {@see $scripts}; without them it has one script, `DFLT`, whose
     * default language lists the given features. Lookup indices are handed out in the order in which the features
     * first name a lookup. The table is returned with the index of every lookup, for rules that apply other lookups.
     *
     * @param array<string, array<string, array{type:int, subtables:list<string>, flag?:int, markFilteringSet?:int}>> $features tag => named lookups; a key `tag:name` tells features of one tag apart, and the scripts name them by that key
     * @param null|array<string, array{features?:list<string>, required?:null|string, languages?:array<string, array{features?:list<string>, required?:null|string}>}> $scripts scripts by tag with the features and the required feature of their default language, which they lack without both, and their other language systems by tag
     * @param array<string, array{type:int, subtables:list<string>, flag?:int, markFilteringSet?:int}> $unreferenced lookups that only contextual rules apply, so no feature names them
     *
     * @return array{table:string, lookupIndices:array<string,int>}
     */
    public static function layoutTable(array $features, ?string $requiredFeature = null, array $unreferenced = [], ?array $scripts = null): array
    {
        $lookups = [];
        $lookupIndices = [];

        foreach ([$features, [$unreferenced]] as $namedFeatures) {
            foreach ($namedFeatures as $namedLookups) {
                foreach ($namedLookups as $name => $lookup) {
                    if (!isset($lookupIndices[$name])) {
                        $lookupIndices[$name] = count($lookups);
                        $lookups[] = $lookup;
                    }
                }
            }
        }

        $featureKeys = array_keys($features);
        $tagOf = static fn (string $key): string => strstr($key, ':', true) ?: $key;
        $scripts ??= ['DFLT' => ['features' => $featureKeys, 'required' => $requiredFeature]];

        $scriptRecords = pack('n', count($scripts));
        $scriptTables = '';
        $scriptOffset = 2 + (6 * count($scripts));

        foreach ($scripts as $tag => $script) {
            $languages = $script['languages'] ?? [];
            $hasDefault = isset($script['features']) || isset($script['required']);
            $headerSize = 4 + (6 * count($languages));
            $default = $hasDefault ? self::languageSystem($script['required'] ?? null, $script['features'] ?? [], $featureKeys) : '';
            $languageOffset = $headerSize + strlen($default);
            $languageRecords = '';
            $languageTables = '';

            foreach ($languages as $languageTag => $language) {
                $table = self::languageSystem($language['required'] ?? null, $language['features'] ?? [], $featureKeys);
                $languageRecords .= $languageTag . pack('n', $languageOffset);
                $languageTables .= $table;
                $languageOffset += strlen($table);
            }

            $scriptTable = pack('n2', $hasDefault ? $headerSize : 0, count($languages)) . $languageRecords . $default . $languageTables;
            $scriptRecords .= $tag . pack('n', $scriptOffset);
            $scriptTables .= $scriptTable;
            $scriptOffset += strlen($scriptTable);
        }

        $scriptList = $scriptRecords . $scriptTables;

        $featureList = pack('n', count($featureKeys));
        $offset = 2 + (count($featureKeys) * 6);
        $bodies = '';

        foreach ($features as $key => $namedLookups) {
            $body = pack('n2', 0, count($namedLookups))
                . self::uint16s(array_map(static fn (string $name): int => $lookupIndices[$name], array_keys($namedLookups)));
            $featureList .= $tagOf($key) . pack('n', $offset);
            $bodies .= $body;
            $offset += strlen($body);
        }

        $featureList .= $bodies;
        $lookupList = pack('n', count($lookups));
        $offset = 2 + (count($lookups) * 2);
        $bodies = '';

        foreach ($lookups as $lookup) {
            $lookupList .= pack('n', $offset);
            $headerSize = 6 + (2 * count($lookup['subtables'])) + (isset($lookup['markFilteringSet']) ? 2 : 0);
            $header = pack('n3', $lookup['type'], $lookup['flag'] ?? 0, count($lookup['subtables']));
            $subtableOffset = $headerSize;

            foreach ($lookup['subtables'] as $subtable) {
                $header .= pack('n', $subtableOffset);
                $subtableOffset += strlen($subtable);
            }

            if (isset($lookup['markFilteringSet'])) {
                $header .= pack('n', $lookup['markFilteringSet']);
            }

            $body = $header . implode('', $lookup['subtables']);
            $bodies .= $body;
            $offset += strlen($body);
        }

        $lookupList .= $bodies;
        $table = pack('N', 0x00010000);
        $table .= pack('n3', 10, 10 + strlen($scriptList), 10 + strlen($scriptList) + strlen($featureList));

        return ['table' => $table . $scriptList . $featureList . $lookupList, 'lookupIndices' => $lookupIndices];
    }

    /**
     * A language system table: no lookup order, the feature it requires by its index in the feature list, or
     * 0xFFFF when it requires none, and the features it lists by their indices.
     *
     * @param null|string $required the key of the feature it requires
     * @param list<string> $tags the keys of the features it lists
     * @param list<string> $featureKeys the keys of every feature of the table
     */
    private static function languageSystem(?string $required, array $tags, array $featureKeys): string
    {
        $index = static function (string $key) use ($featureKeys): int {
            $index = array_search($key, $featureKeys, true);

            if ($index === false) {
                throw new RuntimeException(sprintf('The language system names the feature %s, which the table does not have.', $key));
            }

            return $index;
        };

        return pack('n3', 0, $required === null ? 0xFFFF : $index($required), count($tags))
            . self::uint16s(array_map($index, $tags));
    }

    /**
     * A GDEF table. Its version grows with what it carries.
     *
     * @param list<string> $markFilteringSets coverage tables, one per set
     */
    public static function glyphDefinition(
        ?string $glyphClasses = null,
        ?string $markAttachmentClasses = null,
        array $markFilteringSets = []
    ): string {
        $hasAttachmentClasses = $markAttachmentClasses !== null;
        $hasFilteringSets = $markFilteringSets !== [];
        // Version 1.2 added the mark attachment classes and the mark filtering sets; 1.3 the variation store.
        $version = $hasFilteringSets || $hasAttachmentClasses ? 0x00010002 : 0x00010000;
        $headerSize = 10 + ($hasAttachmentClasses || $hasFilteringSets ? 2 : 0) + ($hasFilteringSets ? 2 : 0);
        $table = pack('N', $version) . str_repeat("\0", $headerSize - 4);
        $cursor = $headerSize;
        $blocks = '';

        // The mark filtering sets follow the header directly, which is where font tools put them.
        if ($hasFilteringSets) {
            // The coverage offsets of the sets are 32 bits wide.
            $setTable = pack('n2', 1, count($markFilteringSets)) . str_repeat("\0", count($markFilteringSets) * 4);
            $setOffset = strlen($setTable);
            $coverages = '';

            foreach ($markFilteringSets as $index => $coverage) {
                $setTable = substr_replace($setTable, pack('N', $setOffset), 4 + ($index * 4), 4);
                $coverages .= $coverage;
                $setOffset += strlen($coverage);
            }

            $table = substr_replace($table, pack('n', $cursor), 12, 2);
            $blocks .= $setTable . $coverages;
            $cursor += strlen($setTable) + strlen($coverages);
        }

        if ($glyphClasses !== null) {
            $table = substr_replace($table, pack('n', $cursor), 4, 2);
            $blocks .= $glyphClasses;
            $cursor += strlen($glyphClasses);
        }

        if ($hasAttachmentClasses) {
            $table = substr_replace($table, pack('n', $cursor), 10, 2);
            $blocks .= $markAttachmentClasses;
        }

        return $table . $blocks;
    }

    /**
     * The legacy `kern` table, version 0, with one horizontal subtable of format 0.
     *
     * @param list<array{0:int,1:int,2:int}> $pairs left glyph, right glyph and the adjustment
     */
    public static function legacyKern(array $pairs): string
    {
        $keys = array_map(static fn (array $pair): int => ($pair[0] << 16) | $pair[1], $pairs);
        array_multisort($keys, $pairs);
        $body = '';

        foreach ($pairs as [$left, $right, $adjustment]) {
            $body .= pack('n3', $left, $right, $adjustment & 0xFFFF);
        }

        return pack('n2', 0, 1) . pack('n3', 0, 14 + strlen($body), 0x0001) . pack('n4', count($pairs), 0, 0, 0) . $body;
    }

    /**
     * The glyph ids of a coverage table, in its order.
     *
     * @return list<int>
     */
    private static function coveredGlyphs(string $coverage): array
    {
        $glyphs = [];

        for ($index = 0; $index < self::uint16At($coverage, 2); $index++) {
            if (self::uint16At($coverage, 0) === 1) {
                $glyphs[] = self::uint16At($coverage, 4 + ($index * 2));

                continue;
            }

            for ($glyph = self::uint16At($coverage, 4 + ($index * 6)); $glyph <= self::uint16At($coverage, 6 + ($index * 6)); $glyph++) {
                $glyphs[] = $glyph;
            }
        }

        return $glyphs;
    }

    private static function uint16At(string $data, int $offset): int
    {
        $value = unpack('nvalue', substr($data, $offset, 2));

        if (!is_array($value) || !is_int($value['value'])) {
            throw new RuntimeException('The coverage table is too short.');
        }

        return $value['value'];
    }

    /**
     * @param array<array-key, int|string> $values
     *
     * @return list<int>
     */
    private static function ids(array $values): array
    {
        return array_map(static fn (int|string $value): int => (int) $value, array_values($values));
    }

    /**
     * @param array<array-key, int> $values
     */
    private static function uint16s(array $values): string
    {
        $values = array_values($values);

        return $values === [] ? '' : pack('n*', ...array_map(static fn (int $value): int => $value & 0xFFFF, $values));
    }
}
