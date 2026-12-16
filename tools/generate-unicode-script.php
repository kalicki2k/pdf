<?php

/**
 * Writes the source of Kalle\Pdf\Internal\Text\UnicodeScript from the Unicode Character Database.
 *
 * Download Scripts.txt and PropertyValueAliases.txt of one Unicode version into a directory
 * (https://www.unicode.org/Public/UCD/<version>/ucd/) and run this script with the directory as its argument:
 *
 *   php tools/generate-unicode-script.php /path/to/ucd > src/Internal/Text/UnicodeScript.php
 *
 * The data files are subject to the Unicode License, of which LICENSE-UNICODE.txt carries the notice.
 */

declare(strict_types=1);

final class UnicodeScriptGenerator
{
    private const string SCRIPTS_FILE = 'Scripts.txt';

    private const string ALIASES_FILE = 'PropertyValueAliases.txt';

    private const string UNKNOWN = 'Zzzz';


    public function generate(string $directory): string
    {
        $codes = $this->readCodes(self::file($directory, self::ALIASES_FILE));
        [$version, $ranges] = $this->readScripts(self::file($directory, self::SCRIPTS_FILE), $codes);

        $names = array_values(array_unique(array_column($ranges, 3)));
        $positions = array_flip($names);
        $codesInOrder = [];

        foreach ($names as $position => $name) {
            $codesInOrder[$position] = $codes[$name];
        }

        $lines = implode('', array_map(
            static fn (array $range): string => sprintf("        0x%06X, 0x%06X, %d,\n", $range[0], $range[1], $positions[$range[3]]),
            $ranges
        ));
        $codeLines = implode('', array_map(
            static fn (array $slice): string => '        '.implode(', ', array_map(static fn (string $code): string => "'".$code."'", $slice)).",\n",
            array_chunk($codesInOrder, 8)
        ));

        return str_replace(
            ['{{VERSION}}', '{{CODES}}', '{{RANGES}}'],
            [$version, rtrim($codeLines), rtrim($lines)],
            <<<'PHP'
<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

/**
 * The script of every character of Unicode {{VERSION}} by its ISO 15924 code, which tells the script of a text and
 * so which script of a font's layout applies to it. A character that belongs to no single script is Common or
 * Inherited, and one that is not assigned has the code Zzzz. The tables are generated from the Unicode Character
 * Database by tools/generate-unicode-script.php, and LICENSE-UNICODE.txt carries the license notice.
 */
final class UnicodeScript
{
    public const string COMMON = 'Zyyy';

    public const string INHERITED = 'Zinh';

    public const string UNKNOWN = 'Zzzz';

    /** @var list<string> the codes in the order in which the ranges name them */
    private const array CODES = [
{{CODES}}
    ];

    /** @var list<int> every run of characters of one script: its first character, its last one and the position of its code */
    private const array RANGES = [
{{RANGES}}
    ];

    /**
     * The script a character belongs to, as its ISO 15924 code.
     */
    public static function of(int $codePoint): string
    {
        $range = self::rangeOf($codePoint);

        return $range === null ? self::UNKNOWN : self::CODES[self::RANGES[$range + 2]];
    }

    /**
     * The script of every character of a text as a layout segments the text by script: a character that is Common,
     * Inherited or not assigned, such as a space, a digit or an accent, takes the script of the character before it
     * or, before the first character that belongs to a script, the script of that one. The characters of a text
     * none of which belongs to a script have none, given as an empty string.
     *
     * @param list<int> $codePoints
     *
     * @return list<string> the ISO 15924 code of the script of every character
     */
    public static function resolve(array $codePoints): array
    {
        $scripts = [];
        $script = '';

        foreach ($codePoints as $codePoint) {
            $script = self::own($codePoint) ?? $script;
            $scripts[] = $script;
        }

        $first = '';

        foreach ($scripts as $script) {
            if ($script !== '') {
                $first = $script;

                break;
            }
        }

        for ($index = 0; $index < count($scripts) && $scripts[$index] === ''; $index++) {
            $scripts[$index] = $first;
        }

        return $scripts;
    }

    /**
     * The script of a character when it belongs to one of its own, and so is neither Common, Inherited nor not
     * assigned.
     */
    private static function own(int $codePoint): ?string
    {
        $script = self::of($codePoint);

        return $script === self::COMMON || $script === self::INHERITED || $script === self::UNKNOWN ? null : $script;
    }

    /**
     * The position of the range that holds a character, or null when none does.
     */
    private static function rangeOf(int $codePoint): ?int
    {
        $ranges = self::RANGES;
        $low = 0;
        $high = count($ranges) - 3;

        while ($low <= $high) {
            $middle = $low + (intdiv($high - $low, 6) * 3);

            if ($codePoint < $ranges[$middle]) {
                $high = $middle - 3;
            } elseif ($codePoint > $ranges[$middle + 1]) {
                $low = $middle + 3;
            } else {
                return $middle;
            }
        }

        return null;
    }
}

PHP
        );
    }

    /**
     * The ISO 15924 code of every script by its long name.
     *
     * @return array<string, string>
     */
    private function readCodes(string $aliases): array
    {
        preg_match_all('/^sc\s*;\s*(\w+)\s*;\s*([^;\s]+)/m', $aliases, $matches, PREG_SET_ORDER);
        $codes = [];

        foreach ($matches as $match) {
            $codes[$match[2]] = $match[1];
        }

        return $codes;
    }

    /**
     * The runs of consecutive characters of one script, in the order of the characters. The file groups its lines by
     * script and leaves out every character that is not assigned, so the lines are sorted and the gaps between them
     * become runs of the Unknown script.
     *
     * @param array<string, string> $codes
     *
     * @return array{0: string, 1: list<array{0: int, 1: int, 2: string, 3: string}>} the version and the ranges: first character, last one, code and name
     *
     * @throws RuntimeException when the file names no version, a script without code or two ranges that overlap
     */
    private function readScripts(string $scripts, array $codes): array
    {
        if (!preg_match('/^# Scripts-([0-9.]+)\.txt/m', $scripts, $version)) {
            throw new RuntimeException('Scripts.txt names no version.');
        }

        $lines = [];

        foreach (explode("\n", $scripts) as $line) {
            if (!preg_match('/^([0-9A-F]+)(?:\.\.([0-9A-F]+))?\s*;\s*(\w+)\s*#/', $line, $match)) {
                continue;
            }

            if (!isset($codes[$match[3]])) {
                throw new RuntimeException(sprintf('The script %s has no ISO 15924 code.', $match[3]));
            }

            $lines[] = [(int) hexdec($match[1]), (int) hexdec($match[2] === '' ? $match[1] : $match[2]), $codes[$match[3]], $match[3]];
        }

        usort($lines, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        $ranges = [];
        $append = static function (int $first, int $last, string $code, string $name) use (&$ranges): void {
            $behind = $ranges[count($ranges) - 1] ?? null;

            if ($behind !== null && $behind[3] === $name && $behind[1] + 1 === $first) {
                $ranges[count($ranges) - 1][1] = $last;

                return;
            }

            $ranges[] = [$first, $last, $code, $name];
        };
        $behind = -1;

        foreach ($lines as [$first, $last, $code, $name]) {
            if ($first <= $behind) {
                throw new RuntimeException(sprintf('The lines %04X and %04X overlap.', $behind, $first));
            }

            if ($first > $behind + 1) {
                $append($behind + 1, $first - 1, self::UNKNOWN, 'Unknown');
            }

            $append($first, $last, $code, $name);
            $behind = $last;
        }

        if ($behind < 0x10FFFF) {
            $append($behind + 1, 0x10FFFF, self::UNKNOWN, 'Unknown');
        }

        return [$version[1], $ranges];
    }

    private static function file(string $directory, string $name): string
    {
        $content = file_get_contents($directory.'/'.$name);

        if ($content === false) {
            throw new RuntimeException(sprintf('The file %s is missing.', $name));
        }

        return $content;
    }
}

echo (new UnicodeScriptGenerator())->generate($argv[1] ?? '');
