<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

use Kalle\Pdf\Exception\InvalidFontException;
use Kalle\Pdf\Internal\Font\FontUnits;
use Kalle\Pdf\Internal\Font\GlyphPositioning;
use Kalle\Pdf\Internal\Font\GlyphRun;
use Kalle\Pdf\Internal\Font\GlyphSubstitution;
use Kalle\Pdf\Internal\Font\LegacyKernTable;
use Kalle\Pdf\Internal\Font\OpenTypeTags;
use Kalle\Pdf\Internal\Font\ShapingEnvironment;
use Kalle\Pdf\Internal\Font\TrueTypeFontAsset;
use WeakMap;

/**
 * Maps code points of one font to glyphs and applies the OpenType layout that the font carries: first its
 * default substitutions such as ligatures, then its horizontal adjustments such as kerning, each script of the
 * text with the features its script of the font holds for the language of the text. It works on the font's own
 * tables alone, so it needs no shaping library.
 */
final class FontShaper
{
    /**
     * The features that a layout applies by default to horizontal text written from left to right, as a shaping
     * engine applies them. `rvrn` acts before all others; the features a text asks for act with them and switch off
     * every one they name with false. The features that place marks and `curs`, which joins glyphs vertically, move
     * nothing in a line of a PDF, which leaves the marks to the glyph outlines.
     */
    private const array FEATURES = [
        'rvrn', 'abvm', 'blwm', 'ccmp', 'locl', 'mark', 'mkmk', 'rlig', 'calt', 'clig', 'curs', 'dist', 'kern', 'liga', 'rclt', 'ltra', 'ltrm',
    ];

    /** @var WeakMap<TrueTypeFontAsset, ?ShapingEnvironment> */
    private static WeakMap $environments;

    /**
     * Maps the code points of a text in one font to glyphs and shapes them with the layout the font carries: every
     * script of the text with the features of that script of the font for the language of the text. A font without
     * layout data yields one glyph per character without adjustments.
     *
     * @param list<int> $codePoints
     * @param null|list<string> $scripts the script of every code point, as {@see UnicodeScript::resolve()} gives them; null to take them from the code points
     * @param string $language the language of the text as a BCP 47 tag, or an empty string when it names none
     * @param array<string, bool> $features the OpenType features the text asks for by tag, on or off
     *
     * @return list<ShapedGlyph>
     */
    public static function shape(TrueTypeFontAsset $font, array $codePoints, ?array $scripts = null, string $language = '', array $features = []): array
    {
        $characters = self::characters($font, $codePoints);
        $scripts ??= UnicodeScript::resolve($codePoints);
        $environment = self::environment($font);

        if ($environment === null) {
            return array_map(
                static fn (array $cluster): ShapedGlyph => new ShapedGlyph($font->glyphIdForCodePoint($cluster['character']), $cluster['codePoints'], 0, 0),
                $characters
            );
        }

        $glyphs = [];

        // A text in several scripts is shaped script by script, as each takes the features of its own script of the font.
        foreach (self::scriptRuns($characters, $scripts) as $run) {
            array_push(
                $glyphs,
                ...self::shapeRun($font, $environment, $run['characters'], OpenTypeTags::forScript($run['script']), $language, $features)
            );
        }

        return $glyphs;
    }

    /**
     * The characters of a text as the font shows them, normalised the way a shaping engine does it. The
     * syllables of Hangul take their form first, see {@see formSyllables()}. A character that no mark follows is
     * shown as it is when the font has it, otherwise as the parts it is made of as far as the font has them. One
     * with marks behind it is decomposed as far as the font has the parts, the marks are ordered by their
     * combining class, and the character takes back the marks that form a character with it which the font has.
     * A text in decomposed form, as macOS and some databases hand it over, shows the glyphs of the composed
     * characters that way. A character that is default ignorable, such as a soft hyphen, shows no glyph; it
     * still keeps the marks behind the character before it from joining it.
     *
     * @param list<int> $codePoints
     *
     * @return list<array{character:int, codePoints:list<int>, index:int}> the character that is shown, the code points of the text it stands for and the position of its first one in the text; of a decomposed character, only the first part carries the code points
     */
    public static function characters(TrueTypeFontAsset $font, array $codePoints): array
    {
        $characters = [];
        $entries = self::formSyllables($codePoints, $font);
        $count = count($entries);

        for ($index = 0; $index < $count; $index++) {
            $entry = $entries[$index];

            if ($index + 1 === $count || !UnicodeNormalization::isMark($entries[$index + 1]['character'])) {
                array_push($characters, ...self::decomposeCharacter($entry, $font, true));

                continue;
            }

            // The character and the marks behind it form one cluster.
            $cluster = [];

            for (; $index < $count && ($cluster === [] || UnicodeNormalization::isMark($entries[$index]['character'])); $index++) {
                array_push($cluster, ...self::decomposeCharacter($entries[$index], $font, false));
            }

            --$index;
            self::orderMarks($cluster);
            array_push($characters, ...self::composeCluster($cluster, $font));
        }

        return array_values(array_filter(
            $characters,
            static fn (array $character): bool => !UnicodeNormalization::isDefaultIgnorable($character['character'])
        ));
    }

    /**
     * The syllables of Hangul of a text in the form the font shows them. Jamo that form a precomposed syllable
     * become that syllable when the font has it, and a precomposed syllable becomes its jamo when the font
     * lacks it but has them. A font never shows a syllable next to the jamo it is made of, as Hangul fonts are
     * not designed to mix both: a leading and a vowel jamo that a trailing jamo follows stay as they are unless
     * the font has the syllable of all three, and a syllable without a trailing jamo that one follows falls
     * back to its jamo when the font lacks the longer syllable but has them.
     *
     * @param list<int> $codePoints
     *
     * @return list<array{character:int, codePoints:list<int>, index:int}> the character and the code points of the text it stands for; of a syllable that became its jamo, only the first one carries them
     */
    private static function formSyllables(array $codePoints, TrueTypeFontAsset $font): array
    {
        $characters = [];
        $count = count($codePoints);

        for ($index = 0; $index < $count; $index++) {
            $codePoint = $codePoints[$index];
            $next = $codePoints[$index + 1] ?? null;
            $behind = $codePoints[$index + 2] ?? null;
            $character = ['character' => $codePoint, 'codePoints' => [$codePoint], 'index' => $index];

            if (UnicodeNormalization::isLeadingJamo($codePoint) && $next !== null && UnicodeNormalization::isVowelJamo($next)) {
                // A leading jamo and a vowel jamo, which a trailing jamo may follow. A trailing jamo of the old Hangul
                // forms no precomposed syllable, and then the jamo stay as they are.
                $syllable = UnicodeNormalization::composeSyllable($codePoint, $next);

                if ($behind !== null && UnicodeNormalization::isTrailingJamo($behind)) {
                    $syllable = $syllable === null ? null : UnicodeNormalization::composeSyllable($syllable, $behind);
                    $codePointsOfSyllable = [$codePoint, $next, $behind];
                    $consumed = 2;
                } else {
                    $codePointsOfSyllable = [$codePoint, $next];
                    $consumed = 1;
                }

                if ($syllable !== null && $font->hasGlyph($syllable)) {
                    $characters[] = ['character' => $syllable, 'codePoints' => $codePointsOfSyllable, 'index' => $index];
                    $index += $consumed;

                    continue;
                }

                // The jamo stay as they are.
                $characters[] = $character;

                continue;
            }

            if (UnicodeNormalization::isSyllable($codePoint)) {
                [$leading, $vowel, $last] = UnicodeNormalization::jamo($codePoint);
                $trailing = $next !== null && UnicodeNormalization::isTrailingJamo($next) ? $next : null;
                $syllable = $trailing === null ? null : UnicodeNormalization::composeSyllable($codePoint, $trailing);

                // A syllable without a trailing jamo takes one that follows when the font has the longer syllable.
                if ($trailing !== null && $syllable !== null && $font->hasGlyph($syllable)) {
                    $characters[] = ['character' => $syllable, 'codePoints' => [$codePoint, $trailing], 'index' => $index];
                    ++$index;

                    continue;
                }

                $hasGlyph = $font->hasGlyph($codePoint);
                $hasJamo = $font->hasGlyph($leading) && $font->hasGlyph($vowel) && ($last === 0 || $font->hasGlyph($last));

                // A syllable the font lacks shows its jamo when the font has them, and so does one without a trailing
                // jamo that one follows.
                if ($hasJamo && (!$hasGlyph || ($last === 0 && $trailing !== null))) {
                    $characters[] = ['character' => $leading, 'codePoints' => [$codePoint], 'index' => $index];
                    $characters[] = ['character' => $vowel, 'codePoints' => [], 'index' => $index];

                    if ($last !== 0) {
                        $characters[] = ['character' => $last, 'codePoints' => [], 'index' => $index];
                    }

                    continue;
                }
            }

            $characters[] = $character;
        }

        return $characters;
    }

    /**
     * A character decomposed as far as the font has every part, otherwise the character itself. A character
     * that the font has and that no mark follows stays as it is even when the font has its parts. A precomposed
     * syllable of Hangul takes only its shortest form even within a cluster: the marks behind it form no syllable
     * with its parts, and the syllable glyphs of a font are not made of its jamo glyphs. The first part stands
     * for the code points of the character.
     *
     * @param array{character:int, codePoints:list<int>, index:int} $character
     *
     * @return list<array{character:int, codePoints:list<int>, index:int}>
     */
    private static function decomposeCharacter(array $character, TrueTypeFontAsset $font, bool $shortest): array
    {
        $codePoint = $character['character'];
        $shortest = $shortest || UnicodeNormalization::isSyllable($codePoint);
        $parts = $shortest && $font->hasGlyph($codePoint) ? null : self::decomposeInto($codePoint, $font, $shortest);

        if ($parts === null) {
            return [$character];
        }

        $characters = [['character' => $parts[0], 'codePoints' => $character['codePoints'], 'index' => $character['index']]];

        foreach (array_slice($parts, 1) as $part) {
            $characters[] = ['character' => $part, 'codePoints' => [], 'index' => $character['index']];
        }

        return $characters;
    }

    /**
     * The canonical decomposition of a character into the parts the font has, or null when the font lacks one,
     * in which case the character is not decomposed. With $shortest, the parts stop where the font has them,
     * which is what a character without marks behind it shows; otherwise a cluster is taken down to its
     * smallest parts before it is composed again.
     *
     * @return null|non-empty-list<int>
     */
    private static function decomposeInto(int $codePoint, TrueTypeFontAsset $font, bool $shortest): ?array
    {
        $parts = UnicodeNormalization::decompose($codePoint);

        if ($parts === null || ($parts[1] !== 0 && !$font->hasGlyph($parts[1]))) {
            return null;
        }

        $behind = $parts[1] === 0 ? [] : [$parts[1]];

        if ($shortest && $font->hasGlyph($parts[0])) {
            return [$parts[0], ...$behind];
        }

        $leading = self::decomposeInto($parts[0], $font, $shortest);

        if ($leading === null && !$font->hasGlyph($parts[0])) {
            return null;
        }

        return [...($leading ?? [$parts[0]]), ...$behind];
    }

    /**
     * Orders the marks of a cluster by their combining class; marks of the same class keep their order.
     *
     * @param list<array{character:int, codePoints:list<int>, index:int}> $cluster
     */
    private static function orderMarks(array &$cluster): void
    {
        $count = count($cluster);

        for ($start = 0; $start < $count; $start++) {
            if (UnicodeNormalization::combiningClass($cluster[$start]['character']) === 0) {
                continue;
            }

            $end = $start + 1;

            while ($end < $count && UnicodeNormalization::combiningClass($cluster[$end]['character']) !== 0) {
                ++$end;
            }

            for ($position = $start + 1; $position < $end; $position++) {
                $character = $cluster[$position];
                $class = UnicodeNormalization::combiningClass($character['character']);
                $behind = $position - 1;

                while ($behind >= $start && UnicodeNormalization::combiningClass($cluster[$behind]['character']) > $class) {
                    $cluster[$behind + 1] = $cluster[$behind];
                    --$behind;
                }

                $cluster[$behind + 1] = $character;
            }

            $start = $end - 1;
        }
    }

    /**
     * The first character of a cluster and every character without a combining class behind it take back the
     * marks that form a character with them which the font has. A mark composes with such a character only
     * when nothing, or only marks of a lower class, lie between them.
     *
     * @param list<array{character:int, codePoints:list<int>, index:int}> $cluster
     *
     * @return list<array{character:int, codePoints:list<int>, index:int}>
     */
    private static function composeCluster(array $cluster, TrueTypeFontAsset $font): array
    {
        $composed = [$cluster[0]];
        $starterIndex = 0;

        foreach (array_slice($cluster, 1) as $character) {
            $class = UnicodeNormalization::combiningClass($character['character']);
            $previousClass = UnicodeNormalization::combiningClass($composed[count($composed) - 1]['character']);
            $starter = $composed[$starterIndex];
            $composition = null;

            if (UnicodeNormalization::isMark($character['character'])
                && (count($composed) - 1 === $starterIndex || $previousClass < $class)
            ) {
                $composition = UnicodeNormalization::compose($starter['character'], $character['character']);
            }

            if ($composition !== null && $font->hasGlyph($composition)) {
                $starter['character'] = $composition;
                array_push($starter['codePoints'], ...$character['codePoints']);
                $composed[$starterIndex] = $starter;

                continue;
            }

            $composed[] = $character;

            if ($class === 0) {
                $starterIndex = count($composed) - 1;
            }
        }

        return $composed;
    }

    private static function environment(TrueTypeFontAsset $font): ?ShapingEnvironment
    {
        self::$environments ??= new WeakMap();

        return self::$environments[$font] ??= ShapingEnvironment::load($font);
    }

    /**
     * The characters of a text in runs of one script each, in which a layout shapes them.
     *
     * @param list<array{character:int, codePoints:list<int>, index:int}> $characters
     * @param list<string> $scripts
     *
     * @return list<array{script:string, characters:list<array{character:int, codePoints:list<int>, index:int}>}>
     */
    private static function scriptRuns(array $characters, array $scripts): array
    {
        $scriptsOfCharacters = [];

        foreach ($characters as $character) {
            $scriptsOfCharacters[] = $scripts[$character['index']] ?? '';
        }

        $runs = [];
        $start = 0;
        $count = count($characters);

        // A run ends where the script changes and behind the last character.
        for ($index = 1; $index <= $count; $index++) {
            if ($index < $count && $scriptsOfCharacters[$index] === $scriptsOfCharacters[$start]) {
                continue;
            }

            $runs[] = ['script' => $scriptsOfCharacters[$start], 'characters' => array_slice($characters, $start, $index - $start)];
            $start = $index;
        }

        return $runs;
    }

    /**
     * Shapes the characters of one script: the substitutions of the font, then its positions, and the legacy kerning
     * where no positioning feature kerns.
     *
     * @param list<array{character:int, codePoints:list<int>, index:int}> $characters
     * @param list<string> $scriptTags
     * @param array<string, bool> $features
     *
     * @return list<ShapedGlyph>
     */
    private static function shapeRun(TrueTypeFontAsset $font, ShapingEnvironment $environment, array $characters, array $scriptTags, string $language, array $features): array
    {
        $run = new GlyphRun(
            $environment->classes,
            count($font->widthsByGlyphId) - 1,
            $environment->recognizeMarksByUnicode ? UnicodeNormalization::isMark(...) : null
        );

        foreach ($characters as $character) {
            $run->items[] = $run->item($font->glyphIdForCodePoint($character['character']), $character['codePoints'], $character['character']);
        }

        if ($environment->substitution() !== null) {
            try {
                self::applyFeatures($run, $environment->substitution(), $scriptTags, $language, $features);
            } catch (InvalidFontException) {
                $environment->dropSubstitution();
            }
        }

        $kerned = false;

        if ($environment->positioning() !== null) {
            try {
                $kerned = self::applyFeatures($run, $environment->positioning(), $scriptTags, $language, $features);
            } catch (InvalidFontException) {
                $environment->dropPositioning();
            }
        }

        if (!$kerned && $environment->legacyKern() !== null) {
            try {
                self::applyLegacyKerning($run, $environment->legacyKern());
            } catch (InvalidFontException) {
                $environment->dropLegacyKern();
            }
        }

        $unitsPerEm = $environment->unitsPerEm;

        return array_map(
            static fn (array $item): ShapedGlyph => new ShapedGlyph(
                $item['glyph'],
                $item['codePoints'],
                FontUnits::inThousandths($item['advance'], $unitsPerEm),
                FontUnits::inThousandths($item['offset'], $unitsPerEm)
            ),
            $run->items
        );
    }

    /**
     * Applies the lookups of the features that are on for a text through a GSUB or GPOS table, in the stages a
     * layout applies them in: the required feature and `rvrn` come first, the other features after them, every
     * lookup of a stage once and in the order of the lookup list. A positioning table has one stage.
     *
     * @param list<string> $scriptTags
     * @param array<string, bool> $features
     *
     * @return bool whether the `kern` feature, or a required feature of that tag, is among the ones applied
     */
    private static function applyFeatures(GlyphRun $run, GlyphSubstitution|GlyphPositioning $applier, array $scriptTags, string $language, array $features): bool
    {
        $languageSystem = $applier->table()->selectLanguageSystem($scriptTags, OpenTypeTags::forLanguage($language));
        $enabled = array_fill_keys(self::FEATURES, true);

        foreach ($features as $tag => $on) {
            $enabled[$tag] = $on;
        }

        $first = [];
        $second = [];
        $kerned = false;

        foreach ($enabled as $tag => $on) {
            $tag = (string) $tag;

            if (!$on || ($lookups = $languageSystem->lookupsOfFeature($tag)) === []) {
                continue;
            }


            if ($tag === 'rvrn') {
                array_push($first, ...$lookups);
            } else {
                array_push($second, ...$lookups);
            }

            $kerned = $kerned || $tag === 'kern';
        }

        $required = $languageSystem->requiredFeature();

        if ($required !== null) {
            // The required feature acts with the feature of its tag when the text names that one, else it comes first.
            $withItsFeature = $required['tag'] !== 'rvrn' && array_key_exists($required['tag'], $enabled);

            if ($withItsFeature) {
                array_push($second, ...$required['lookups']);
            } else {
                array_push($first, ...$required['lookups']);
            }
            $kerned = $kerned || $required['tag'] === 'kern';
        }

        foreach ($applier instanceof GlyphSubstitution ? [$first, $second] : [[...$first, ...$second]] as $lookups) {
            if ($lookups !== []) {
                $lookups = array_values(array_unique($lookups));
                sort($lookups);
                self::applyLookups($run, $applier, $lookups);
            }
        }

        return $kerned;
    }

    /**
     * Applies the given lookups in the order given, which is that of the lookup list. A lookup that consumed glyphs
     * continues behind them.
     *
     * @param list<int> $lookupIndices
     */
    private static function applyLookups(GlyphRun $run, GlyphSubstitution|GlyphPositioning $applier, array $lookupIndices): void
    {
        $table = $applier->table();
        $run->allowNestedApplications();
        /** @var null|array<int, true> $glyphs the glyphs of the run, read again when a substitution changed them */
        $glyphs = null;

        foreach ($lookupIndices as $lookupIndex) {
            if ($applier->isDisabled($lookupIndex)) {
                continue;
            }

            try {
                $run->useLookup($table->lookup($lookupIndex));

                // A lookup whose coverage holds none of the glyphs of the run changes nothing in it.
                $touches = $applier->touches($glyphs ??= array_fill_keys(array_column($run->items, 'glyph'), true), $lookupIndex);
            } catch (InvalidFontException) {
                $applier->disable($lookupIndex);

                continue;
            }

            if (!$touches) {
                continue;
            }

            // The glyphs as they are before the lookup, for the case that it cannot be read. The copy is taken
            // once per lookup: one per glyph would make every change to the glyphs copy them all.
            $itemsBefore = $run->items;
            // A lookup is tried at the glyphs it starts with only: at any other glyph its subtables would find nothing.
            $covered = $applier->covered($lookupIndex);
            $index = 0;
            $count = $run->count();

            while ($index < $count) {
                // A glyph that the lookup ignores is left alone. A lookup that another one applies does not
                // check this; its flags only decide which glyphs it takes as the ones that follow.
                if (!isset($covered[$run->items[$index]['glyph']]) || $run->isSkipped($index)) {
                    ++$index;

                    continue;
                }

                try {
                    $consumed = $applier->apply($run, $lookupIndex, $index);
                } catch (InvalidFontException) {
                    // A lookup that cannot be read is dropped, and the glyphs return to how they were before
                    // it, as if it had never applied.
                    $run->items = $itemsBefore;
                    $applier->disable($lookupIndex);

                    continue 2;
                }

                if ($consumed > 0 && $applier instanceof GlyphSubstitution) {
                    $glyphs = null;
                    $count = $run->count();
                }

                $index += $consumed > 0 ? $consumed : 1;
            }
        }
    }

    /**
     * A glyph is kerned with the next one that is not a mark, which then continues the pairs.
     */
    private static function applyLegacyKerning(GlyphRun $run, LegacyKernTable $kern): void
    {
        $run->ignoreMarks();
        $index = 0;

        while (($next = $run->next($index)) !== null) {
            $run->move($index, 0, $kern->adjustment($run->glyphAt($index), $run->glyphAt($next)));
            $index = $next;
        }
    }
}
