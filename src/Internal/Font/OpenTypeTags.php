<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

/**
 * The tags with which a layout addresses the script and the language systems of a font's GSUB and GPOS tables: for
 * a script, given as its ISO 15924 code, and for a language, given as a BCP 47 language tag. A layout tries the
 * tags of a script or language in the order given here and takes the first one the font has.
 */
final class OpenTypeTags
{
    /**
     * The scripts that the specification of the layout tables knows under a tag of their own besides the one made of
     * their ISO 15924 code.
     */
    private const array NEW_SCRIPT_TAGS = [
        'Beng' => 'bng2', 'Deva' => 'dev2', 'Gujr' => 'gjr2', 'Guru' => 'gur2', 'Knda' => 'knd2',
        'Mlym' => 'mlm2', 'Orya' => 'ory2', 'Taml' => 'tml2', 'Telu' => 'tel2', 'Mymr' => 'mym2',
    ];

    /** The scripts whose tag differs from their ISO 15924 code in more than the case of its first letter */
    private const array OTHER_SCRIPT_TAGS = [
        'Zmth' => 'math', 'Hira' => 'kana', 'Hrkt' => 'kana', 'Laoo' => 'lao ', 'Yiii' => 'yi  ',
        'Nkoo' => 'nko ', 'Vaii' => 'vai ',
    ];

    /** @var array<string, list<string>> */
    private static array $tagsByLanguage = [];

    /**
     * The script tags to try for a script, as a shaping engine tries them: the tag of the Indic scripts with the
     * number 3, then with the number 2, then the tag made of the ISO 15924 code with a lowercase first letter. A
     * text without a script has none to try, so that the default scripts take their place.
     *
     * @return list<string>
     */
    public static function forScript(string $script): array
    {
        if ($script === '') {
            return [];
        }

        $tags = [];
        $new = self::NEW_SCRIPT_TAGS[$script] ?? null;

        if ($new !== null) {
            if ($new !== 'mym2') {
                $tags[] = substr($new, 0, 3).'3';
            }

            $tags[] = $new;
        }

        $tags[] = self::OTHER_SCRIPT_TAGS[$script] ?? strtolower($script);

        return $tags;
    }

    /**
     * The language system tags to try for a language, as a shaping engine tries them. A language of a subtag the
     * tables do not know yields no tag, so that the default language system takes its place.
     *
     * @return list<string>
     */
    public static function forLanguage(string $language): array
    {
        return self::$tagsByLanguage[$language] ??= self::languageTags($language);
    }

    /**
     * @return list<string>
     */
    private static function languageTags(string $language): array
    {
        // The letters of a language tag carry no case of their own.
        $tag = strtolower($language);

        // A tag that lies entirely in private use names no language.
        if (str_starts_with($tag, 'x-')) {
            return [];
        }

        // The tag ends where a subtag of one letter starts an extension.
        $end = preg_match('/-\w-/', $tag, $extension) === 1 ? (int) strpos($tag, $extension[0]) : strlen($tag);
        $subtags = explode('-', substr($tag, 0, $end));

        // The languages that take a tag only for certain scripts, regions or variants come first.
        foreach (OpenTypeLanguageTags::RULES as [$expected, $comparison, $needed, $tags]) {
            if ($comparison === OpenTypeLanguageTags::WHOLE_TAG ? $tag !== $expected
                : ($comparison === OpenTypeLanguageTags::LANGUAGE_PREFIX && !str_starts_with($tag.'-', $expected.'-'))) {
                continue;
            }

            foreach ($needed as $subtag) {
                if (!in_array($subtag, array_slice($subtags, 1), true)) {
                    continue 2;
                }
            }

            return $tags;
        }

        // A tag whose second subtag has three letters names its language there, in an extended language subtag.
        [$first, $second] = [$subtags[0], $subtags[1] ?? ''];

        if ($second !== '' && $end >= 6 && strlen($second) === 3 && ctype_alpha($second[0])) {
            $first = $second;
        }

        if (strlen($first) === 2) {
            return OpenTypeLanguageTags::TWO_LETTERS[$first] ?? [];
        }

        if (strlen($first) !== 3) {
            return [];
        }

        if (isset(OpenTypeLanguageTags::THREE_LETTERS[$first])) {
            return OpenTypeLanguageTags::THREE_LETTERS[$first];
        }

        if (isset(OpenTypeLanguageTags::THREE_LETTERS_SEVERAL[$first])) {
            return OpenTypeLanguageTags::THREE_LETTERS_SEVERAL[$first];
        }

        // A subtag of three letters that the tables leave out stands for a language whose tag they do not guess.
        if (in_array($first, OpenTypeLanguageTags::BLOCKED, true)) {
            return [];
        }

        // Any other subtag of three letters is taken for an ISO 639-3 code, which makes a tag in capital letters.
        return [strtoupper($first).' '];
    }
}
