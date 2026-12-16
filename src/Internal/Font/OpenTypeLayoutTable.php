<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\Exception\InvalidFontException;

/**
 * The script, feature and lookup lists of a GSUB or GPOS table, plus what both of them share: matching of
 * contextual subtables and their lookup records.
 */
final class OpenTypeLayoutTable
{
    private const int MATCH_GLYPH = 0;
    private const int MATCH_CLASS = 1;
    private const int MATCH_COVERAGE = 2;

    private const int FLAG_USE_MARK_FILTERING_SET = 0x0010;

    /**
     * The scripts of the font by tag, each with its language systems by tag at the offset of its table. The default
     * language system, which has no tag, lies under an empty tag.
     *
     * @var null|array<string, array<string, int>>
     */
    private ?array $scripts = null;

    /** @var array<string, OpenTypeLanguageSystem> the language systems selected so far, by script and language tags */
    private array $selections = [];

    /** @var array<int, array{type:int, flag:int, markFilteringSet:?int, subtables:list<int>}> */
    private array $lookups = [];
    /** @var array<int, array<int, int>> for each coverage table, by its offset, the place of the glyphs looked up so far, −1 for a glyph it does not hold */
    private array $coverageIndexes = [];
    /** @var array<int, array<int, int>> for each class definition, by its offset, the class of the glyphs looked up so far */
    private array $classes = [];

    public function __construct(
        private readonly OpenTypeReader $reader,
        private readonly int $offset
    ) {}

    /**
     * Returns null when the font has no such table or its header is not version 1.
     */
    public static function load(OpenTypeReader $fontReader, string $tag): ?self
    {
        $table = $fontReader->table($tag);

        if ($table === null || $table['length'] < 10) {
            return null;
        }

        $reader = $fontReader->within($table['offset'], $table['length']);

        try {
            if ($reader->uint32($table['offset']) >> 16 !== 1) {
                return null;
            }

            $reader->assertRoom($table['offset'] + 4, 6);
        } catch (InvalidFontException) {
            return null;
        }

        return new self($reader, $table['offset']);
    }

    /**
     * The language system that applies to a text: that of the first of its scripts that the font has, and of the
     * default scripts DFLT, dflt and latn in that order when it has none of them; in that script, that of the first of
     * its languages that the script has, and else its default language system. A font that has none for the text
     * yields a language system without features.
     *
     * @param list<string> $scriptTags
     * @param list<string> $languageTags
     */
    public function selectLanguageSystem(array $scriptTags, array $languageTags): OpenTypeLanguageSystem
    {
        $key = implode(',', $scriptTags).'|'.implode(',', $languageTags);

        return $this->selections[$key] ??= new OpenTypeLanguageSystem($this, $this->languageSystemOffset($scriptTags, $languageTags));
    }

    public function reader(): OpenTypeReader
    {
        return $this->reader;
    }

    /**
     * The place of a glyph in the coverage table at an offset, or null when the table does not hold it. The
     * table's data is searched once for a glyph; its place is kept.
     */
    public function coverageIndex(int $offset, int $glyphId): ?int
    {
        $index = $this->coverageIndexes[$offset][$glyphId] ??= CoverageTable::indexOf($this->reader, $offset, $glyphId) ?? -1;

        return $index < 0 ? null : $index;
    }

    /**
     * The class of a glyph in the class definition at an offset. Its data is searched once for a glyph; the
     * class is kept.
     */
    public function classOf(int $offset, int $glyphId): int
    {
        return $this->classes[$offset][$glyphId] ??= ClassDefinitionTable::classOf($this->reader, $offset, $glyphId);
    }

    /**
     * @return array{type:int, flag:int, markFilteringSet:?int, subtables:list<int>}
     */
    public function lookup(int $index): array
    {
        return $this->lookups[$index] ??= $this->readLookup($index);
    }

    /**
     * A subtable with the type and the place it has once an extension is followed, which states both of a
     * subtable of another type.
     *
     * @return array{0: int, 1: int}
     */
    public function subtable(int $type, int $offset, int $extensionType): array
    {
        while ($type === $extensionType) {
            $type = $this->reader->uint16($offset + 2);
            $offset += $this->reader->uint32($offset + 4);
        }

        return [$type, $offset];
    }

    /**
     * Matches the contextual rule that starts with the glyph at $index. Backtrack, input and look-ahead
     * sequences are compared with the glyphs that the lookup does not ignore around and after $index.
     *
     * @return null|array{end:int, targets:list<int>, records:list<array{sequenceIndex:int, lookupIndex:int}>}
     */
    public function matchContext(int $subtable, bool $chained, GlyphRun $run, int $index): ?array
    {
        $candidate = match ($this->reader->uint16($subtable)) {
            1 => $this->glyphRules($subtable, $chained, $run, $index),
            2 => $this->classRules($subtable, $chained, $run, $index),
            3 => $this->coverageRules($subtable, $chained, $run, $index),
            default => null,
        };

        if ($candidate === null) {
            return null;
        }

        foreach ($candidate['rules'] as $rule) {
            $match = $this->matchRule($candidate, $rule, $run, $index);

            if ($match !== null) {
                return $match;
            }
        }

        return null;
    }

    /**
     * The offset of the language system for a text, or null when the font has none for it.
     *
     * @param list<string> $scriptTags
     * @param list<string> $languageTags
     */
    private function languageSystemOffset(array $scriptTags, array $languageTags): ?int
    {
        $this->scripts ??= $this->readScriptList();
        $script = null;

        foreach ([...$scriptTags, 'DFLT', 'dflt', 'latn'] as $candidate) {
            if (isset($this->scripts[$candidate])) {
                $script = $this->scripts[$candidate];

                break;
            }
        }

        if ($script === null) {
            return null;
        }

        // A language system tagged dflt takes the place of the default one when a script lacks that.
        foreach ([...$languageTags, 'dflt', ''] as $candidate) {
            if (isset($script[$candidate])) {
                return $script[$candidate];
            }
        }

        return null;
    }

    /**
     * @return array<string, array<string, int>>
     */
    private function readScriptList(): array
    {
        $reader = $this->reader;
        $scriptList = $this->offset + $reader->uint16($this->offset + 4);
        $scriptCount = $reader->uint16($scriptList);

        $reader->assertRoom($scriptList + 2, $scriptCount * 6);

        $scripts = [];

        for ($index = 0; $index < $scriptCount; $index++) {
            $record = $scriptList + 2 + ($index * 6);
            $tag = $reader->tag($record);
            $script = $scriptList + $reader->uint16($record + 4);
            $defaultOffset = $reader->uint16($script);
            $languageSystemCount = $reader->uint16($script + 2);

            $reader->assertRoom($script + 4, $languageSystemCount * 6);

            $languageSystems = $defaultOffset === 0 ? [] : ['' => $script + $defaultOffset];

            for ($position = 0; $position < $languageSystemCount; $position++) {
                $record = $script + 4 + ($position * 6);
                $languageTag = $reader->tag($record);
                $offset = $reader->uint16($record + 4);

                if ($offset !== 0) {
                    $languageSystems[$languageTag] ??= $script + $offset;
                }
            }

            $scripts[$tag] ??= $languageSystems;
        }

        return $scripts;
    }

    /**
     * The tag of the feature at a position of the feature list, or null when the list has no such position.
     */
    public function featureTag(int $featureIndex): ?string
    {
        $reader = $this->reader;
        $featureList = $this->offset + $reader->uint16($this->offset + 6);

        if ($featureIndex >= $reader->uint16($featureList)) {
            return null;
        }

        return $reader->tag($featureList + 2 + ($featureIndex * 6));
    }

    /**
     * The lookups that the feature at a position of the feature list names.
     *
     * @return list<int>
     */
    public function lookupsOfFeatureIndex(int $featureIndex): array
    {
        $reader = $this->reader;
        $featureList = $this->offset + $reader->uint16($this->offset + 6);
        $feature = $featureList + $reader->uint16($featureList + 2 + ($featureIndex * 6) + 4);
        $count = $reader->uint16($feature + 2);

        $reader->assertRoom($feature + 4, $count * 2);

        $indices = [];

        for ($position = 0; $position < $count; $position++) {
            $indices[] = $reader->uint16($feature + 4 + ($position * 2));
        }

        return $indices;
    }

    /**
     * @return array{type:int, flag:int, markFilteringSet:?int, subtables:list<int>}
     */
    private function readLookup(int $index): array
    {
        $reader = $this->reader;
        $lookupList = $this->offset + $reader->uint16($this->offset + 8);

        if ($index >= $reader->uint16($lookupList)) {
            throw new InvalidFontException(sprintf('Layout lookup %d does not exist.', $index));
        }

        $lookup = $lookupList + $reader->uint16($lookupList + 2 + ($index * 2));
        $flag = $reader->uint16($lookup + 2);
        $subtableCount = $reader->uint16($lookup + 4);

        $reader->assertRoom($lookup + 6, $subtableCount * 2);

        $subtables = [];

        for ($position = 0; $position < $subtableCount; $position++) {
            $subtableOffset = $reader->uint16($lookup + 6 + ($position * 2));

            if ($subtableOffset !== 0) {
                $subtables[] = $lookup + $subtableOffset;
            }
        }

        return [
            'type' => $reader->uint16($lookup),
            'flag' => $flag,
            'markFilteringSet' => ($flag & self::FLAG_USE_MARK_FILTERING_SET) !== 0
                ? $reader->uint16($lookup + 6 + ($subtableCount * 2))
                : null,
            'subtables' => $subtables,
        ];
    }

    /**
     * Format 1: rules grouped by the glyph they start with.
     *
     * @return null|array{kind:int, classes:array{0:int,1:int,2:int}, rules:list<array{backtrack:list<int>, input:list<int>, lookahead:list<int>, records:list<array{sequenceIndex:int, lookupIndex:int}>}>}
     */
    private function glyphRules(int $subtable, bool $chained, GlyphRun $run, int $index): ?array
    {
        $reader = $this->reader;
        $coverageIndex = $this->coverageIndex($subtable + $reader->uint16($subtable + 2), $run->glyphAt($index));

        if ($coverageIndex === null || $coverageIndex >= $reader->uint16($subtable + 4)) {
            return null;
        }

        $ruleSetOffset = $reader->uint16($subtable + 6 + ($coverageIndex * 2));

        if ($ruleSetOffset === 0) {
            return null;
        }

        $ruleSet = $subtable + $ruleSetOffset;
        $ruleCount = $reader->uint16($ruleSet);

        $reader->assertRoom($ruleSet + 2, $ruleCount * 2);

        $rules = [];

        for ($position = 0; $position < $ruleCount; $position++) {
            $rule = $ruleSet + $reader->uint16($ruleSet + 2 + ($position * 2));
            $rules[] = $chained ? $this->readChainRule($rule) : $this->readRule($rule);
        }

        return ['kind' => self::MATCH_GLYPH, 'classes' => [0, 0, 0], 'rules' => $rules];
    }

    /**
     * Format 2: rules grouped by the class of the glyph they start with, with classes compared against class
     * definition tables. Class 0 is every glyph that a class definition does not list.
     *
     * @return null|array{kind:int, classes:array{0:int,1:int,2:int}, rules:list<array{backtrack:list<int>, input:list<int>, lookahead:list<int>, records:list<array{sequenceIndex:int, lookupIndex:int}>}>}
     */
    private function classRules(int $subtable, bool $chained, GlyphRun $run, int $index): ?array
    {
        $reader = $this->reader;
        $glyph = $run->glyphAt($index);

        if ($this->coverageIndex($subtable + $reader->uint16($subtable + 2), $glyph) === null) {
            return null;
        }

        if ($chained) {
            $classes = [
                $subtable + $reader->uint16($subtable + 4),
                $subtable + $reader->uint16($subtable + 6),
                $subtable + $reader->uint16($subtable + 8),
            ];
            $ruleSetCount = $reader->uint16($subtable + 10);
            $ruleSetOffsets = $subtable + 12;
        } else {
            $classes = [0, $subtable + $reader->uint16($subtable + 4), 0];
            $ruleSetCount = $reader->uint16($subtable + 6);
            $ruleSetOffsets = $subtable + 8;
        }

        $class = $this->classOf($classes[1], $glyph);

        if ($class >= $ruleSetCount) {
            return null;
        }

        $ruleSetOffset = $reader->uint16($ruleSetOffsets + ($class * 2));

        if ($ruleSetOffset === 0) {
            return null;
        }

        $ruleSet = $subtable + $ruleSetOffset;
        $ruleCount = $reader->uint16($ruleSet);

        $reader->assertRoom($ruleSet + 2, $ruleCount * 2);

        $rules = [];

        for ($position = 0; $position < $ruleCount; $position++) {
            $rule = $ruleSet + $reader->uint16($ruleSet + 2 + ($position * 2));
            $rules[] = $chained ? $this->readChainRule($rule) : $this->readRule($rule);
        }

        return ['kind' => self::MATCH_CLASS, 'classes' => $classes, 'rules' => $rules];
    }

    /**
     * Format 3: one rule whose sequences are coverage tables.
     *
     * @return null|array{kind:int, classes:array{0:int,1:int,2:int}, rules:list<array{backtrack:list<int>, input:list<int>, lookahead:list<int>, records:list<array{sequenceIndex:int, lookupIndex:int}>}>}
     */
    private function coverageRules(int $subtable, bool $chained, GlyphRun $run, int $index): ?array
    {
        $reader = $this->reader;

        if ($chained) {
            $backtrackCount = $reader->uint16($subtable + 2);
            $backtrackOffsets = $subtable + 4;
            $cursor = $backtrackOffsets + ($backtrackCount * 2);
            $inputCount = $reader->uint16($cursor);
            $inputOffsets = $cursor + 2;
            $cursor = $inputOffsets + ($inputCount * 2);
            $lookaheadCount = $reader->uint16($cursor);
            $lookaheadOffsets = $cursor + 2;
            $cursor = $lookaheadOffsets + ($lookaheadCount * 2);
            $recordCount = $reader->uint16($cursor);
            $recordOffset = $cursor + 2;
        } else {
            // The count of the lookup records stands behind the count of the glyphs; their coverage offsets follow, and the records come behind them.
            $backtrackCount = 0;
            $lookaheadCount = 0;
            $inputCount = $reader->uint16($subtable + 2);
            $backtrackOffsets = 0;
            $lookaheadOffsets = 0;
            $recordCount = $reader->uint16($subtable + 4);
            $inputOffsets = $subtable + 6;
            $recordOffset = $inputOffsets + ($inputCount * 2);
        }

        if ($inputCount === 0
            || $this->coverageIndex($subtable + $reader->uint16($inputOffsets), $run->glyphAt($index)) === null
        ) {
            return null;
        }

        $backtrack = [];
        $input = [];
        $lookahead = [];

        for ($position = 0; $position < $backtrackCount; $position++) {
            $backtrack[] = $subtable + $reader->uint16($backtrackOffsets + ($position * 2));
        }

        for ($position = 1; $position < $inputCount; $position++) {
            $input[] = $subtable + $reader->uint16($inputOffsets + ($position * 2));
        }

        for ($position = 0; $position < $lookaheadCount; $position++) {
            $lookahead[] = $subtable + $reader->uint16($lookaheadOffsets + ($position * 2));
        }

        return [
            'kind' => self::MATCH_COVERAGE,
            'classes' => [0, 0, 0],
            'rules' => [[
                'backtrack' => $backtrack,
                'input' => $input,
                'lookahead' => $lookahead,
                'records' => $this->readRecords($recordOffset, $recordCount),
            ]],
        ];
    }

    /**
     * @return array{backtrack:list<int>, input:list<int>, lookahead:list<int>, records:list<array{sequenceIndex:int, lookupIndex:int}>}
     */
    private function readRule(int $rule): array
    {
        $reader = $this->reader;
        $glyphCount = $reader->uint16($rule);
        $recordCount = $reader->uint16($rule + 2);

        if ($glyphCount === 0) {
            throw new InvalidFontException('A contextual rule must name at least one input glyph.');
        }

        $recordOffset = $rule + 2 + ($glyphCount * 2);
        $reader->assertRoom($rule + 4, ($glyphCount - 1) * 2);
        $input = [];

        for ($position = 1; $position < $glyphCount; $position++) {
            $input[] = $reader->uint16($rule + 2 + ($position * 2));
        }

        return [
            'backtrack' => [],
            'input' => $input,
            'lookahead' => [],
            'records' => $this->readRecords($recordOffset, $recordCount),
        ];
    }

    /**
     * Backtrack count and sequence, input count and the sequence behind the first glyph, look-ahead count and
     * sequence, then the count of the records and the records.
     *
     * @return array{backtrack:list<int>, input:list<int>, lookahead:list<int>, records:list<array{sequenceIndex:int, lookupIndex:int}>}
     */
    private function readChainRule(int $rule): array
    {
        $reader = $this->reader;
        $backtrackCount = $reader->uint16($rule);
        $inputCountOffset = $rule + 2 + ($backtrackCount * 2);
        $inputCount = $reader->uint16($inputCountOffset);
        $inputOffset = $inputCountOffset + 2;
        $lookaheadCountOffset = $inputOffset + (($inputCount - 1) * 2);
        $lookaheadCount = $reader->uint16($lookaheadCountOffset);
        $lookaheadOffset = $lookaheadCountOffset + 2;
        $recordCountOffset = $lookaheadOffset + ($lookaheadCount * 2);

        if ($inputCount === 0) {
            throw new InvalidFontException('A chained contextual rule must name at least one input glyph.');
        }

        $reader->assertRoom($rule + 2, ($backtrackCount + $inputCount - 1 + $lookaheadCount) * 2);

        $backtrack = [];
        $input = [];
        $lookahead = [];

        for ($position = 0; $position < $backtrackCount; $position++) {
            $backtrack[] = $reader->uint16($rule + 2 + ($position * 2));
        }

        for ($position = 1; $position < $inputCount; $position++) {
            $input[] = $reader->uint16($inputOffset + (($position - 1) * 2));
        }

        for ($position = 0; $position < $lookaheadCount; $position++) {
            $lookahead[] = $reader->uint16($lookaheadOffset + ($position * 2));
        }

        return [
            'backtrack' => $backtrack,
            'input' => $input,
            'lookahead' => $lookahead,
            'records' => $this->readRecords($recordCountOffset + 2, $reader->uint16($recordCountOffset)),
        ];
    }

    /**
     * @return list<array{sequenceIndex:int, lookupIndex:int}>
     */
    private function readRecords(int $offset, int $count): array
    {
        $reader = $this->reader;

        $reader->assertRoom($offset, $count * 4);

        $records = [];

        for ($position = 0; $position < $count; $position++) {
            $records[] = [
                'sequenceIndex' => $reader->uint16($offset + ($position * 4)),
                'lookupIndex' => $reader->uint16($offset + ($position * 4) + 2),
            ];
        }

        return $records;
    }

    /**
     * @param array{kind:int, classes:array{0:int,1:int,2:int}, rules:list<array{backtrack:list<int>, input:list<int>, lookahead:list<int>, records:list<array{sequenceIndex:int, lookupIndex:int}>}>} $candidate
     * @param array{backtrack:list<int>, input:list<int>, lookahead:list<int>, records:list<array{sequenceIndex:int, lookupIndex:int}>} $rule
     *
     * @return null|array{end:int, targets:list<int>, records:list<array{sequenceIndex:int, lookupIndex:int}>}
     */
    private function matchRule(array $candidate, array $rule, GlyphRun $run, int $index): ?array
    {
        $position = $index;

        foreach ($rule['backtrack'] as $expected) {
            $position = $run->previous($position);

            if ($position === null || !$this->matches($candidate, 0, $expected, $run->glyphAt($position))) {
                return null;
            }
        }

        $targets = [$index];
        $position = $index;

        foreach ($rule['input'] as $expected) {
            $position = $run->next($position);

            if ($position === null || !$this->matches($candidate, 1, $expected, $run->glyphAt($position))) {
                return null;
            }

            $targets[] = $position;
        }

        foreach ($rule['lookahead'] as $expected) {
            $position = $run->next($position);

            if ($position === null || !$this->matches($candidate, 2, $expected, $run->glyphAt($position))) {
                return null;
            }
        }

        return ['end' => $targets[count($targets) - 1] + 1, 'targets' => $targets, 'records' => $rule['records']];
    }

    /**
     * @param array{kind:int, classes:array{0:int,1:int,2:int}} $candidate
     */
    private function matches(array $candidate, int $sequence, int $expected, int $glyphId): bool
    {
        return match ($candidate['kind']) {
            self::MATCH_GLYPH => $expected === $glyphId,
            self::MATCH_CLASS => $this->classOf($candidate['classes'][$sequence], $glyphId) === $expected,
            default => $this->coverageIndex($expected, $glyphId) !== null,
        };
    }
}
