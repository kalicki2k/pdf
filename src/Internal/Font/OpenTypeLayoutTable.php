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

    /**
     * @param array<int, int> $alternateFeatures the offset of the feature table that the location puts in place of the listed one, by the position of the feature in the feature list; −1 for one without lookups
     * @param array<int, array{default:bool, lookups:list<int>}> $variedLookups for each feature whose lookups vary with conditions: whether it keeps the lookups of the feature, and those that its conditions add at the location
     */
    public function __construct(
        private readonly OpenTypeReader $reader,
        private readonly int $offset,
        private readonly array $alternateFeatures = [],
        private readonly array $variedLookups = []
    ) {}

    /**
     * Returns null when the font has no such table or its header is not version 1.
     *
     * A table of version 1.1 names conditions under which a feature is replaced by another one, and from
     * version 1.1 of the feature variations on, conditions under which a feature takes other lookups. Both
     * are read wherever the font stands: also at its default instance, and when it is not variable at all.
     */
    public static function load(
        OpenTypeReader $fontReader,
        string $tag,
        ?VariationLocation $location = null,
        ?EvaluatedVariationStore $conditionStore = null
    ): ?self {
        $table = $fontReader->table($tag);

        if ($table === null || $table['length'] < 10) {
            return null;
        }

        $reader = $fontReader->within($table['offset'], $table['length']);
        $version = $reader->uint32($table['offset']);

        if ($version >> 16 !== 1) {
            return null;
        }

        $reader->assertRoom($table['offset'] + 4, 6);
        $alternates = [];
        $varied = [];

        if ($version >= 0x00010001) {
            $reader->assertRoom($table['offset'] + 10, 4);
            $variations = $reader->uint32($table['offset'] + 10);

            if ($variations !== 0) {
                try {
                    [$alternates, $varied] = self::featureVariations(
                        $reader,
                        $table['offset'] + $variations,
                        $location ?? VariationLocation::atDefaults(),
                        $conditionStore
                    );
                } catch (InvalidFontException) {
                    // Variations that turn out to be broken are left out, as a shaping engine drops them; the rest
                    // of the table stays.
                }
            }
        }

        return new self($reader, $table['offset'], $alternates, $varied);
    }

    /**
     * What the feature variations of a table hold at a location: the features that the first record whose
     * conditions all hold puts in place of the listed ones, and the lookups of the features whose lookups
     * vary with conditions.
     *
     * @return array{0: array<int, int>, 1: array<int, array{default:bool, lookups:list<int>}>}
     */
    private static function featureVariations(OpenTypeReader $reader, int $variations, VariationLocation $location, ?EvaluatedVariationStore $store): array
    {
        $reader->assertRoom($variations, 8);
        $minor = $reader->uint16($variations + 2);

        if ($reader->uint16($variations) !== 1) {
            return [[], []];
        }

        $recordCount = $reader->uint32($variations + 4);
        $reader->assertRoom($variations + 8, $recordCount * 8);
        $alternates = [];

        for ($record = 0; $record < $recordCount; $record++) {
            $recordOffset = $variations + 8 + ($record * 8);
            $conditions = $reader->uint32($recordOffset);

            // A record without conditions holds for every location.
            if ($conditions !== 0 && !self::conditionsHold($reader, $variations + $conditions, $location, $store)) {
                continue;
            }

            $substitution = $reader->uint32($recordOffset + 4);

            if ($substitution !== 0) {
                $alternates = self::substitutedFeatures($reader, $variations + $substitution);
            }

            break;
        }

        $varied = [];

        // Version 1.1 added, behind these records, records that give a feature other lookups wherever conditions hold.
        if ($minor >= 1) {
            $cursor = $variations + 8 + ($recordCount * 8);
            $reader->assertRoom($cursor, 4);
            $count = $reader->uint32($cursor);
            $reader->assertRoom($cursor + 4, $count * 6);

            for ($record = 0; $record < $count; $record++) {
                $entry = $cursor + 4 + ($record * 6);

                // The first record of a feature is the one that counts.
                $varied[$reader->uint16($entry)] ??= self::variedLookups($reader, $variations + $reader->uint32($entry + 2), $location, $store);
            }
        }

        return [$alternates, $varied];
    }

    /**
     * The features that a feature table substitution puts in place of the listed ones.
     *
     * @return array<int, int> the offset of the feature table by the position of the feature it replaces; −1 for one that has no lookups
     */
    private static function substitutedFeatures(OpenTypeReader $reader, int $substitution): array
    {
        $reader->assertRoom($substitution, 6);

        if ($reader->uint16($substitution) !== 1) {
            return [];
        }

        $count = $reader->uint16($substitution + 4);
        $reader->assertRoom($substitution + 6, $count * 6);
        $alternates = [];

        for ($position = 0; $position < $count; $position++) {
            $entry = $substitution + 6 + ($position * 6);
            $feature = $reader->uint32($entry + 2);

            // The first substitution of a feature is the one that counts.
            $alternates[$reader->uint16($entry)] ??= $feature === 0 ? -1 : $substitution + $feature;
        }

        return $alternates;
    }

    /**
     * The lookups of a feature where they vary with conditions: those of every condition that holds at the
     * location, and those of the feature itself when its table says that they are added to them. A record
     * without a table, or with one of another version, leaves the feature without lookups.
     *
     * @return array{default:bool, lookups:list<int>}
     */
    private static function variedLookups(OpenTypeReader $reader, int $table, VariationLocation $location, ?EvaluatedVariationStore $store): array
    {
        $none = ['default' => false, 'lookups' => []];

        if ($table === 0) {
            return $none;
        }

        $reader->assertRoom($table, 10);

        if ($reader->uint16($table) !== 1) {
            return $none;
        }

        $addsDefault = ($reader->uint16($table + 4) & 0x0001) !== 0;
        $count = $reader->uint32($table + 6);
        $reader->assertRoom($table + 10, $count * 8);
        $lookups = [];

        for ($record = 0; $record < $count; $record++) {
            $entry = $table + 10 + ($record * 8);
            $condition = $reader->uint32($entry);

            // A record without a condition holds for every location.
            if ($condition !== 0 && !self::conditionHolds($reader, $table + $condition, $location, $store, 0)) {
                continue;
            }

            $list = $reader->uint32($entry + 4);

            if ($list !== 0) {
                $listCount = $reader->uint16($table + $list);
                $reader->assertRoom($table + $list + 2, $listCount * 2);

                for ($position = 0; $position < $listCount; $position++) {
                    $lookups[] = $reader->uint16($table + $list + 2 + ($position * 2));
                }
            }
        }

        return ['default' => $addsDefault, 'lookups' => $lookups];
    }

    /**
     * Whether every condition of a set holds at the location.
     */
    private static function conditionsHold(OpenTypeReader $reader, int $set, VariationLocation $location, ?EvaluatedVariationStore $store): bool
    {
        $count = $reader->uint16($set);
        $reader->assertRoom($set + 2, $count * 4);

        for ($position = 0; $position < $count; $position++) {
            $condition = $reader->uint32($set + 2 + ($position * 4));

            if ($condition !== 0 && !self::conditionHolds($reader, $set + $condition, $location, $store, 0)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether a condition holds at the location: that an axis lies in a range; that a value is positive, which
     * stands written in the condition and is moved by an entry of the variation store of the `GDEF` table; or
     * every, any or none of further conditions. The offsets of further conditions count from the condition
     * that names them. A condition of a format that is not known does not hold.
     */
    private static function conditionHolds(OpenTypeReader $reader, int $condition, VariationLocation $location, ?EvaluatedVariationStore $store, int $depth): bool
    {
        if ($depth > 64) {
            return false;
        }

        switch ($reader->uint16($condition)) {
            case 1:
                $coordinate = $location->coordinates[$reader->uint16($condition + 2)] ?? 0;

                return $reader->int16($condition + 4) <= $coordinate && $coordinate <= $reader->int16($condition + 6);
            case 2:
                $value = $reader->int16($condition + 2);
                $index = $reader->uint32($condition + 4);

                // The largest index says that nothing moves the value.
                if ($index !== 0xFFFFFFFF && $store !== null) {
                    $value += $store->conditionDelta($index >> 16, $index & 0xFFFF);
                }

                return $value > 0;
            case 3:
                $count = $reader->uint8($condition + 2);
                $reader->assertRoom($condition + 3, $count * 3);

                for ($position = 0; $position < $count; $position++) {
                    $offset = $reader->uint24($condition + 3 + ($position * 3));

                    if ($offset !== 0 && !self::conditionHolds($reader, $condition + $offset, $location, $store, $depth + 1)) {
                        return false;
                    }
                }

                return true;
            case 4:
                $count = $reader->uint8($condition + 2);
                $reader->assertRoom($condition + 3, $count * 3);

                for ($position = 0; $position < $count; $position++) {
                    $offset = $reader->uint24($condition + 3 + ($position * 3));

                    if ($offset === 0 || self::conditionHolds($reader, $condition + $offset, $location, $store, $depth + 1)) {
                        return true;
                    }
                }

                return false;
            case 5:
                $offset = $reader->uint24($condition + 2);

                // A condition that is not there holds, so that its negation does not.
                return $offset !== 0 && !self::conditionHolds($reader, $condition + $offset, $location, $store, $depth + 1);
        }

        return false;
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
     * The lookups that the feature at a position of the feature list names at the location: those of the
     * feature that the location puts in its place, if any, and of the conditions that the feature variations
     * say add lookups to it.
     *
     * @return list<int>
     */
    public function lookupsOfFeatureIndex(int $featureIndex): array
    {
        $reader = $this->reader;
        $featureList = $this->offset + $reader->uint16($this->offset + 6);

        // A feature that the location replaces is read where its substitute stands.
        $alternate = $this->alternateFeatures[$featureIndex] ?? null;
        $varied = $this->variedLookups[$featureIndex] ?? null;

        if ($alternate === -1 || ($varied !== null && !$varied['default'])) {
            return $varied['lookups'] ?? [];
        }

        $feature = $alternate ?? $featureList + $reader->uint16($featureList + 2 + ($featureIndex * 6) + 4);
        $count = $reader->uint16($feature + 2);

        $reader->assertRoom($feature + 4, $count * 2);

        $indices = [];

        for ($position = 0; $position < $count; $position++) {
            $indices[] = $reader->uint16($feature + 4 + ($position * 2));
        }

        // A feature whose lookups vary takes those of the conditions that hold, added to its own or in their place.
        return $varied === null ? $indices : [...$indices, ...$varied['lookups']];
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
