<?php

/**
 * Writes the source of Kalle\Pdf\Internal\Text\UnicodeNormalization from the Unicode Character Database.
 *
 * Download UnicodeData.txt, CompositionExclusions.txt, DerivedCoreProperties.txt and ReadMe.txt of one Unicode
 * version into a directory
 * (https://www.unicode.org/Public/UCD/<version>/ucd/) and run this script with the directory as its argument:
 *
 *   php tools/generate-unicode-normalization.php /path/to/ucd > src/Internal/Text/UnicodeNormalization.php
 *
 * The data files are subject to the Unicode License, of which LICENSE-UNICODE.txt carries the notice.
 */

declare(strict_types=1);

final class UnicodeNormalizationGenerator
{
    private const string DATA_FILE = 'UnicodeData.txt';

    private const string EXCLUSIONS_FILE = 'CompositionExclusions.txt';

    private const string READ_ME_FILE = 'ReadMe.txt';

    private const string DERIVED_PROPERTIES_FILE = 'DerivedCoreProperties.txt';

    /**
     * Characters that are default ignorable but shown all the same: the fillers of Hangul, which fonts carry as
     * ordinary glyphs of a width of their own, and the format characters of shorthand.
     */
    private const array SHOWN_ANYWAY = [0x115F, 0x1160, 0x3164, 0xFFA0, 0x1BCA0, 0x1BCA1, 0x1BCA2, 0x1BCA3];

    /** @var array<int, array{category: string, combiningClass: int, decomposition: list<int>}> by code point */
    private array $characters = [];

    /** @var array<int, true> */
    private array $exclusions = [];

    /** @var list<array{0: int, 1: int}> the first and the last character of a range of default ignorable characters */
    private array $defaultIgnorables = [];

    private string $version = '';

    /**
     * @throws RuntimeException when a file of the directory is missing or names no version
     */
    public function generate(string $directory): string
    {
        $this->readVersion(self::file($directory, self::READ_ME_FILE));
        $this->readCharacters(self::file($directory, self::DATA_FILE));
        $this->readExclusions(self::file($directory, self::EXCLUSIONS_FILE));
        $this->readDefaultIgnorables(self::file($directory, self::DERIVED_PROPERTIES_FILE));

        $decompositions = [];

        foreach ($this->characters as $codePoint => $character) {
            $decompositions[] = [$codePoint, ...$this->parts($codePoint, $character['decomposition'])];
        }

        $compositions = self::lines($decompositions, 'composition', static fn (array $entry): string => sprintf(
            "        0x%09X => 0x%04X,\n",
            ($entry[1] << 21) | $entry[2],
            $entry[0]
        ));
        $neverComposed = self::lines($decompositions, 'never', static fn (array $entry): string => sprintf(
            "        0x%04X => [0x%04X, 0x%04X],\n",
            $entry[0],
            $entry[1],
            $entry[2]
        ));
        $singletons = self::lines($decompositions, 'singleton', static fn (array $entry): string => sprintf(
            "        0x%04X => 0x%04X,\n",
            $entry[0],
            $entry[1]
        ));
        $combiningClasses = $this->ranges(
            static fn (array $character): int => $character['combiningClass'],
            static fn (array $range): string => sprintf("        0x%05X, 0x%05X, %d,\n", $range[0], $range[1], $range[2])
        );
        $marks = $this->ranges(
            static fn (array $character): int => str_starts_with($character['category'], 'M') ? 1 : 0,
            static fn (array $range): string => sprintf("        0x%05X, 0x%05X,\n", $range[0], $range[1])
        );
        $defaultIgnorables = implode('', array_map(
            static fn (array $range): string => sprintf("        0x%05X, 0x%05X,\n", $range[0], $range[1]),
            $this->defaultIgnorables
        ));

        return $this->source($compositions, $neverComposed, $singletons, $combiningClasses, $marks, $defaultIgnorables);
    }

    /**
     * The parts of the canonical decomposition of a character and how they are used: composed again by
     * Normalization Form C, never composed again, or the one character that a singleton is made of.
     *
     * @param list<int> $decomposition
     *
     * @return array{0: int, 1: int, 2: 'none'|'composition'|'never'|'singleton'} first part, second part and kind
     */
    private function parts(int $codePoint, array $decomposition): array
    {
        $count = count($decomposition);

        // The syllables of Hangul are composed and decomposed arithmetically.
        if ($count === 0 || ($count === 2 && (
            ($decomposition[0] >= 0x1100 && $decomposition[0] <= 0x11FF)
            || ($codePoint >= 0xAC00 && $codePoint <= 0xD7A3)
        ))) {
            return [0, 0, 'none'];
        }

        if ($count === 1) {
            return [$decomposition[0], 0, 'singleton'];
        }

        // Normalization Form C leaves a character decomposed when it is listed as an exclusion, or when its
        // decomposition starts with a mark.
        $never = isset($this->exclusions[$codePoint]) || $this->characters[$decomposition[0]]['combiningClass'] !== 0;

        return [$decomposition[0], $decomposition[1], $never ? 'never' : 'composition'];
    }

    /**
     * The lines of the decompositions of one kind.
     *
     * @param list<array{0: int, 1: int, 2: int, 3: string}> $decompositions
     * @param callable(array{0: int, 1: int, 2: int, 3: string}): string $format
     */
    private static function lines(array $decompositions, string $kind, callable $format): string
    {
        $lines = [];

        foreach ($decompositions as $decomposition) {
            if ($decomposition[3] === $kind) {
                $lines[] = $format($decomposition);
            }
        }

        return implode('', $lines);
    }

    /**
     * The runs of consecutive characters for which $valueOf gives the same value other than 0, each as its
     * first character, its last character and the value.
     *
     * @param callable(array{category: string, combiningClass: int, decomposition: list<int>}): int $valueOf
     * @param callable(array{0: int, 1: int, 2: int}): string $format
     */
    private function ranges(callable $valueOf, callable $format): string
    {
        $ranges = [];

        foreach ($this->characters as $codePoint => $character) {
            $value = $valueOf($character);

            if ($value === 0) {
                continue;
            }

            $last = count($ranges) - 1;

            if ($last >= 0 && $ranges[$last][2] === $value && $ranges[$last][1] === $codePoint - 1) {
                ++$ranges[$last][1];

                continue;
            }

            $ranges[] = [$codePoint, $codePoint, $value];
        }

        return implode('', array_map($format, $ranges));
    }

    private function readVersion(string $file): void
    {
        $readMe = file_get_contents($file);

        if ($readMe === false || preg_match('/version (\d+\.\d+\.\d+)/i', $readMe, $match) !== 1) {
            throw new RuntimeException(sprintf('"%s" names no Unicode version.', $file));
        }

        $this->version = $match[1];
    }

    private function readCharacters(string $file): void
    {
        $lines = file($file, FILE_IGNORE_NEW_LINES);

        if ($lines === false) {
            throw new RuntimeException(sprintf('Unable to read "%s".', $file));
        }

        foreach ($lines as $line) {
            $fields = explode(';', $line);

            if (count($fields) < 6) {
                continue;
            }

            // A range that stands for many characters of one kind has no class and no decomposition of its own.
            if (str_ends_with($fields[1], ', First>') || str_ends_with($fields[1], ', Last>')) {
                continue;
            }

            $decomposition = [];

            if ($fields[5] !== '' && $fields[5][0] !== '<') {
                $decomposition = array_map(static fn (string $part): int => (int) hexdec($part), explode(' ', $fields[5]));
            }

            $this->characters[(int) hexdec($fields[0])] = [
                'category' => $fields[2],
                'combiningClass' => (int) $fields[3],
                'decomposition' => $decomposition,
            ];
        }

        ksort($this->characters);
    }

    private function readExclusions(string $file): void
    {
        $lines = file($file, FILE_IGNORE_NEW_LINES);

        if ($lines === false) {
            throw new RuntimeException(sprintf('Unable to read "%s".', $file));
        }

        foreach ($lines as $line) {
            $codePoint = trim(strtok($line, '#') ?: '');

            if (preg_match('/^[0-9A-F]{4,6}$/i', $codePoint) === 1) {
                $this->exclusions[(int) hexdec($codePoint)] = true;
            }
        }
    }

    /**
     * The ranges of characters that are default ignorable, which a text shows no glyph for.
     */
    private function readDefaultIgnorables(string $file): void
    {
        $lines = file($file, FILE_IGNORE_NEW_LINES);

        if ($lines === false) {
            throw new RuntimeException(sprintf('Unable to read "%s".', $file));
        }

        foreach ($lines as $line) {
            // A comment follows a number sign, and the property names ranges as well as single characters.
            $entry = trim(strstr($line, '#', true) ?: $line);

            if (preg_match('/^([0-9A-F]{4,6})(?:\.\.([0-9A-F]{4,6}))?\s*;\s*Default_Ignorable_Code_Point$/i', $entry, $match) !== 1) {
                continue;
            }

            $range = [(int) hexdec($match[1]), (int) hexdec($match[2] ?? $match[1])];

            if (!in_array($range[0], self::SHOWN_ANYWAY, true) || !in_array($range[1], self::SHOWN_ANYWAY, true)) {
                $this->defaultIgnorables[] = $range;
            }
        }
    }

    private static function file(string $directory, string $name): string
    {
        $file = rtrim($directory, '/') . '/' . $name;

        if (!is_file($file)) {
            throw new RuntimeException(sprintf('"%s" is missing.', $file));
        }

        return $file;
    }

    private function source(
        string $compositions,
        string $neverComposed,
        string $singletons,
        string $combiningClasses,
        string $marks,
        string $defaultIgnorables
    ): string {
        $template = <<<'PHP'
<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

/**
 * The canonical decompositions, the compositions and the combining classes of Unicode
 * __VERSION__, which a text needs to be normalised the way a shaping engine does it: a
 * character is decomposed as far as the font has the parts, the marks of a cluster are ordered by their
 * combining class, and a base takes back the marks that form a character with it which the font has. A text
 * in decomposed form, as macOS and some databases hand it over, shows the glyphs of the composed characters
 * that way, and a character the font lacks shows its parts. The tables are generated from the Unicode
 * Character Database by tools/generate-unicode-normalization.php, and LICENSE-UNICODE.txt carries the
 * license notice. The syllables of Hangul are composed and decomposed arithmetically, and the characters
 * that are default ignorable are listed by their property.
 */
final class UnicodeNormalization
{
    /** @var array<int, int> a base character in the upper bits with the combining character in the lower 21, and the character they form */
    private const array COMPOSITIONS = [
__COMPOSITIONS__    ];

    /** @var array<int, array{0: int, 1: int}> a character and the two characters it is made of, which are never composed again */
    private const array NEVER_COMPOSED = [
__NEVER_COMPOSED__    ];

    /** @var array<int, int> a character and the one character it is made of, which is never composed again */
    private const array SINGLETONS = [
__SINGLETONS__    ];

    /** @var list<int> the first and the last character of a range and its combining class, three per range in order */
    private const array COMBINING_CLASSES = [
__COMBINING_CLASSES__    ];

    /** @var list<int> the first and the last character of a range of marks, two per range in order */
    private const array MARKS = [
__MARKS__    ];

    /** @var list<int> the first and the last character of a range of characters that are default ignorable, two per range in order */
    private const array DEFAULT_IGNORABLES = [
__DEFAULT_IGNORABLES__    ];

    private const int HANGUL_SBASE = 0xAC00;
    private const int HANGUL_LBASE = 0x1100;
    private const int HANGUL_VBASE = 0x1161;
    private const int HANGUL_TBASE = 0x11A7;
    private const int HANGUL_LCOUNT = 19;
    private const int HANGUL_VCOUNT = 21;
    private const int HANGUL_TCOUNT = 28;
    private const int HANGUL_NCOUNT = __NCOUNT__;
    private const int HANGUL_SCOUNT = __SCOUNT__;

    /** @var null|array<int, array{0: int, 1: int}> the characters of every composition, read from them when first needed */
    private static ?array $decompositions = null;

    /**
     * The combining class of a character. A class of 0 makes it a character that starts a new cluster; marks of a
     * lower class come first within a cluster.
     */
    public static function combiningClass(int $codePoint): int
    {
        $range = self::rangeOf(self::COMBINING_CLASSES, 3, $codePoint);

        return $range === null ? 0 : self::COMBINING_CLASSES[$range + 2];
    }

    /**
     * Whether a character is a combining mark, which belongs to the cluster of the character before it.
     */
    public static function isMark(int $codePoint): bool
    {
        return self::rangeOf(self::MARKS, 2, $codePoint) !== null;
    }

    /**
     * Whether a character is default ignorable: a formatting character which a text shows no glyph for, such as
     * a soft hyphen, a zero-width space or a byte order mark. The fillers of Hangul, which fonts show, are left
     * out.
     */
    public static function isDefaultIgnorable(int $codePoint): bool
    {
        return self::rangeOf(self::DEFAULT_IGNORABLES, 2, $codePoint) !== null;
    }

    /**
     * The position of the range that holds a character, or null when none does. A range is $size entries
     * long and starts with its first character and ends with its last one.
     *
     * @param list<int> $ranges
     */
    private static function rangeOf(array $ranges, int $size, int $codePoint): ?int
    {
        $low = 0;
        $high = count($ranges) - $size;

        while ($low <= $high) {
            $middle = $low + (intdiv($high - $low, 2 * $size) * $size);

            if ($codePoint < $ranges[$middle]) {
                $high = $middle - $size;
            } elseif ($codePoint > $ranges[$middle + 1]) {
                $low = $middle + $size;
            } else {
                return $middle;
            }
        }

        return null;
    }

    /**
     * The canonical decomposition of a character into two characters, the second one 0 when there is only
     * one. Null when the character has no canonical decomposition.
     *
     * @return null|array{0: int, 1: int}
     */
    public static function decompose(int $codePoint): ?array
    {
        $syllable = $codePoint - self::HANGUL_SBASE;

        if ($syllable >= 0 && $syllable < self::HANGUL_SCOUNT) {
            $trailing = $syllable % self::HANGUL_TCOUNT;

            // A syllable with a trailing jamo becomes the syllable without it and the jamo, one without
            // becomes its leading jamo and its vowel jamo.
            return $trailing === 0
                ? [self::HANGUL_LBASE + intdiv($syllable, self::HANGUL_NCOUNT), self::HANGUL_VBASE + intdiv($syllable % self::HANGUL_NCOUNT, self::HANGUL_TCOUNT)]
                : [$codePoint - $trailing, self::HANGUL_TBASE + $trailing];
        }

        self::$decompositions ??= self::readDecompositions();

        return self::$decompositions[$codePoint]
            ?? self::NEVER_COMPOSED[$codePoint]
            ?? (isset(self::SINGLETONS[$codePoint]) ? [self::SINGLETONS[$codePoint], 0] : null);
    }

    /**
     * The character that a base character and the combining character behind it form, or null when they form
     * none.
     */
    public static function compose(int $base, int $combining): ?int
    {
        return self::composeSyllable($base, $combining) ?? self::COMPOSITIONS[(($base << 21) | $combining)] ?? null;
    }

    /**
     * The syllable of Hangul that jamo form: a leading jamo and a vowel jamo, or a syllable without a
     * trailing jamo and one. Null when the two characters form no syllable.
     */
    public static function composeSyllable(int $base, int $combining): ?int
    {
        $leading = self::HANGUL_LBASE;
        $vowel = self::HANGUL_VBASE;
        $trailing = self::HANGUL_TBASE;

        if ($base >= $leading && $base < $leading + self::HANGUL_LCOUNT
            && $combining >= $vowel && $combining < $vowel + self::HANGUL_VCOUNT
        ) {
            // A leading jamo and a vowel jamo form a syllable.
            return self::HANGUL_SBASE
                + (($base - $leading) * self::HANGUL_VCOUNT + ($combining - $vowel)) * self::HANGUL_TCOUNT;
        }

        if ($base >= self::HANGUL_SBASE && $base < self::HANGUL_SBASE + self::HANGUL_SCOUNT
            && ($base - self::HANGUL_SBASE) % self::HANGUL_TCOUNT === 0
            && $combining > $trailing && $combining <= $trailing + self::HANGUL_TCOUNT
        ) {
            // A syllable without a trailing jamo takes one.
            return $base + ($combining - $trailing);
        }

        return null;
    }

    /**
     * The canonical form of a sequence of characters: every character taken down to its smallest parts, with
     * the marks ordered by their combining class. Two sequences of the same canonical form are equal to a
     * reader, such as é and e with an acute accent behind it.
     *
     * @param list<int> $codePoints
     *
     * @return list<int>
     */
    public static function canonicalForm(array $codePoints): array
    {
        $parts = [];

        foreach ($codePoints as $codePoint) {
            self::decomposeFully($codePoint, $parts);
        }

        // Marks of a lower combining class come first, and those of the same class keep their order. A character
        // without a class starts a new cluster and keeps its place.
        $count = count($parts);

        for ($position = 1; $position < $count; $position++) {
            $part = $parts[$position];
            $class = self::combiningClass($part);
            $behind = $position - 1;

            while ($class > 0 && $behind >= 0 && self::combiningClass($parts[$behind]) > $class) {
                $parts[$behind + 1] = $parts[$behind];
                --$behind;
            }

            $parts[$behind + 1] = $part;
        }

        return array_values($parts);
    }

    /**
     * @param list<int> $parts
     */
    private static function decomposeFully(int $codePoint, array &$parts): void
    {
        $decomposition = self::decompose($codePoint);

        if ($decomposition === null) {
            $parts[] = $codePoint;

            return;
        }

        self::decomposeFully($decomposition[0], $parts);

        if ($decomposition[1] !== 0) {
            self::decomposeFully($decomposition[1], $parts);
        }
    }

    /**
     * Whether a character is a leading jamo of Hangul, which a syllable begins with: those of the precomposed
     * syllables and those of the old Hangul.
     */
    public static function isLeadingJamo(int $codePoint): bool
    {
        return ($codePoint >= 0x1100 && $codePoint <= 0x115F) || ($codePoint >= 0xA960 && $codePoint <= 0xA97C);
    }

    /**
     * Whether a character is a vowel jamo of Hangul.
     */
    public static function isVowelJamo(int $codePoint): bool
    {
        return ($codePoint >= 0x1160 && $codePoint <= 0x11A7) || ($codePoint >= 0xD7B0 && $codePoint <= 0xD7C6);
    }

    /**
     * Whether a character is a trailing jamo of Hangul, which a syllable may end with.
     */
    public static function isTrailingJamo(int $codePoint): bool
    {
        return ($codePoint >= 0x11A8 && $codePoint <= 0x11FF) || ($codePoint >= 0xD7CB && $codePoint <= 0xD7FB);
    }

    /**
     * Whether a character is a precomposed syllable of Hangul.
     */
    public static function isSyllable(int $codePoint): bool
    {
        return $codePoint >= self::HANGUL_SBASE && $codePoint < self::HANGUL_SBASE + self::HANGUL_SCOUNT;
    }

    /**
     * The leading jamo, the vowel jamo and the trailing jamo that a precomposed syllable of Hangul is made
     * of; the trailing jamo is 0 when the syllable has none.
     *
     * @return array{0: int, 1: int, 2: int}
     */
    public static function jamo(int $syllable): array
    {
        $offset = $syllable - self::HANGUL_SBASE;
        $trailing = $offset % self::HANGUL_TCOUNT;

        return [
            self::HANGUL_LBASE + intdiv($offset, self::HANGUL_NCOUNT),
            self::HANGUL_VBASE + intdiv($offset % self::HANGUL_NCOUNT, self::HANGUL_TCOUNT),
            $trailing === 0 ? 0 : self::HANGUL_TBASE + $trailing,
        ];
    }

    /**
     * @return array<int, array{0: int, 1: int}>
     */
    private static function readDecompositions(): array
    {
        $decompositions = [];

        foreach (self::COMPOSITIONS as $key => $composed) {
            $decompositions[$composed] = [$key >> 21, $key & 0x1FFFFF];
        }

        return $decompositions;
    }
}

PHP;

        return strtr($template, [
            '__VERSION__' => $this->version,
            '__COMPOSITIONS__' => $compositions,
            '__NEVER_COMPOSED__' => $neverComposed,
            '__SINGLETONS__' => $singletons,
            '__COMBINING_CLASSES__' => $combiningClasses,
            '__MARKS__' => $marks,
            '__DEFAULT_IGNORABLES__' => $defaultIgnorables,
            '__NCOUNT__' => (string) (21 * 28),
            '__SCOUNT__' => (string) (19 * 21 * 28),
        ]);
    }
}

$arguments = $_SERVER['argv'] ?? [];

if (!is_array($arguments) || count($arguments) !== 2 || !is_string($arguments[1])) {
    fwrite(STDERR, "Usage: php tools/generate-unicode-normalization.php <directory of the Unicode Character Database>\n");

    exit(1);
}

try {
    echo (new UnicodeNormalizationGenerator())->generate($arguments[1]);
} catch (RuntimeException $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");

    exit(1);
}
