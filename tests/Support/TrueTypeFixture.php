<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Support;

use RuntimeException;

/**
 * Builds minimal TrueType fonts whose glyphs have no outlines. They carry exactly the tables and values
 * a test needs, so parsing, subsetting and encoding can be checked against known input.
 */
final class TrueTypeFixture
{
    private const string SFNT_VERSION = "\x00\x01\x00\x00";

    /** @var list<string> */
    private static array $writtenFiles = [];

    /**
     * The vertical values are font units and go into the `OS/2` and `post` tables; without them the font has
     * neither. They also go into the `hhea` table and the Windows fields of `OS/2` unless `hhea` and `win`
     * name others.
     *
     * @param array<int, int> $glyphIdByCodePoint
     * @param list<int> $advanceWidths
     * @param list<int> $cmapFormats
     * @param null|array{ascent:int, descent:int, lineGap:int, capHeight:int, xHeight:int, strikeoutPosition:int, strikeoutThickness:int, underlinePosition:int, underlineThickness:int, useTypoMetrics?:bool, hhea?:array{ascent:int, descent:int, lineGap:int}, win?:array{ascent:int, descent:int}} $vertical
     * @param array<string, string> $extraTables further tables by tag, such as GSUB, GPOS, GDEF or `kern`
     * @param null|list<string> $outlines the data of each glyph of the `glyf` table, by glyph id; the glyphs have none without them
     */
    public static function build(
        array $glyphIdByCodePoint,
        array $advanceWidths,
        int $unitsPerEm = 1000,
        array $cmapFormats = [4],
        ?array $vertical = null,
        array $extraTables = [],
        ?array $outlines = null
    ): string {
        $numGlyphs = count($advanceWidths);
        $outlines ??= array_fill(0, $numGlyphs, '');
        $hheaLine = $vertical['hhea'] ?? $vertical ?? [];
        $hhea = self::packUInt32(0x00010000)
            . self::packInt16($hheaLine['ascent'] ?? 800)
            . self::packInt16($hheaLine['descent'] ?? -200)
            . self::packInt16($hheaLine['lineGap'] ?? 0)
            . str_repeat("\0", 24)
            . self::packUInt16($numGlyphs);

        $offsets = [0];

        foreach ($outlines as $outline) {
            $offsets[] = $offsets[count($offsets) - 1] + strlen($outline);
        }

        $tables = [
            'cmap' => self::buildCmapTable($glyphIdByCodePoint, $cmapFormats),
            'glyf' => implode('', $outlines),
            'head' => self::buildHeadTable($unitsPerEm),
            'hhea' => $hhea,
            'hmtx' => implode('', array_map(
                static fn (int $width): string => self::packUInt16($width) . self::packInt16(0),
                $advanceWidths
            )),
            'loca' => implode('', array_map(self::packUInt32(...), $offsets)),
            'maxp' => self::packUInt32(0x00010000) . self::packUInt16($numGlyphs) . str_repeat("\0", 26),
        ];

        if ($vertical !== null) {
            $tables['OS/2'] = self::buildOs2Table($vertical);
            $tables['post'] = self::buildPostTable($vertical);
        }

        return self::assembleSfnt($tables + $extraTables);
    }

    /**
     * Writes a font built with {@see build} into a temporary file. The file name becomes the PostScript name.
     *
     * @param array<int, int> $glyphIdByCodePoint
     * @param list<int> $advanceWidths
     * @param list<int> $cmapFormats
     * @param null|array{ascent:int, descent:int, lineGap:int, capHeight:int, xHeight:int, strikeoutPosition:int, strikeoutThickness:int, underlinePosition:int, underlineThickness:int, useTypoMetrics?:bool, hhea?:array{ascent:int, descent:int, lineGap:int}, win?:array{ascent:int, descent:int}} $vertical
     * @param array<string, string> $extraTables further tables by tag, such as GSUB, GPOS, GDEF or `kern`
     * @param null|list<string> $outlines the data of each glyph of the `glyf` table, by glyph id; the glyphs have none without them
     */
    public static function write(
        string $fileName,
        array $glyphIdByCodePoint,
        array $advanceWidths,
        int $unitsPerEm = 1000,
        array $cmapFormats = [4],
        ?array $vertical = null,
        array $extraTables = [],
        ?array $outlines = null
    ): string {
        $path = sys_get_temp_dir() . '/' . uniqid('kalle-font-', true) . '-' . $fileName . '.ttf';

        if (file_put_contents($path, self::build($glyphIdByCodePoint, $advanceWidths, $unitsPerEm, $cmapFormats, $vertical, $extraTables, $outlines)) === false) {
            throw new RuntimeException(sprintf('Unable to write the temporary font file "%s".', $path));
        }

        self::$writtenFiles[] = $path;

        return $path;
    }

    public static function removeWrittenFiles(): void
    {
        foreach (self::$writtenFiles as $path) {
            @unlink($path);
        }

        self::$writtenFiles = [];
    }

    private static function buildHeadTable(int $unitsPerEm): string
    {
        return self::packUInt32(0x00010000)
            . self::packUInt32(0x00010000)
            . self::packUInt32(0)
            . self::packUInt32(0x5F0F3CF5)
            . self::packUInt16(0)
            . self::packUInt16($unitsPerEm)
            . str_repeat("\0", 16)
            . self::packInt16(0)
            . self::packInt16(-200)
            . self::packInt16(1000)
            . self::packInt16(800)
            . self::packUInt16(0)
            . self::packUInt16(8)
            . self::packInt16(2)
            . self::packInt16(1)
            . self::packInt16(0);
    }

    /**
     * @param array{ascent:int, descent:int, lineGap:int, capHeight:int, xHeight:int, strikeoutPosition:int, strikeoutThickness:int, useTypoMetrics?:bool, win?:array{ascent:int, descent:int}} $vertical
     */
    private static function buildOs2Table(array $vertical): string
    {
        $sharedMetrics = self::packUInt16(650) . self::packUInt16(600) . self::packInt16(0);
        $win = $vertical['win'] ?? ['ascent' => 1000, 'descent' => 250];

        return self::packUInt16(4)
            . self::packInt16(500)
            . self::packUInt16(400)
            . self::packUInt16(5)
            . self::packUInt16(0)
            . $sharedMetrics
            . self::packInt16(75)
            . $sharedMetrics
            . self::packInt16(350)
            . self::packUInt16($vertical['strikeoutThickness'])
            . self::packUInt16($vertical['strikeoutPosition'])
            . self::packInt16(0)
            . str_repeat("\0", 30)
            . self::packUInt16(($vertical['useTypoMetrics'] ?? false) ? 0x80 : 0)
            . self::packUInt16(0x0020)
            . self::packUInt16(0xFFFF)
            . self::packInt16($vertical['ascent'])
            . self::packInt16($vertical['descent'])
            . self::packInt16($vertical['lineGap'])
            . self::packUInt16($win['ascent'])
            . self::packUInt16($win['descent'])
            . self::packUInt32(1)
            . self::packUInt32(0)
            . self::packInt16($vertical['xHeight'])
            . self::packInt16($vertical['capHeight'])
            . self::packUInt16(0)
            . self::packUInt16(32)
            . self::packUInt16(0);
    }

    /**
     * @param array{underlinePosition:int, underlineThickness:int} $vertical
     */
    private static function buildPostTable(array $vertical): string
    {
        return self::packUInt32(0x00030000)
            . self::packInt32(0)
            . self::packInt16($vertical['underlinePosition'])
            . self::packInt16($vertical['underlineThickness'])
            . self::packUInt32(0)
            . self::packUInt32(0)
            . self::packUInt32(0)
            . self::packUInt32(0)
            . self::packUInt32(0);
    }

    /**
     * @param array<int, int> $glyphIdByCodePoint
     * @param list<int> $cmapFormats
     */
    private static function buildCmapTable(array $glyphIdByCodePoint, array $cmapFormats): string
    {
        ksort($glyphIdByCodePoint);
        $subtables = [];
        $offset = 4 + (count($cmapFormats) * 8);

        foreach ($cmapFormats as $format) {
            $data = $format === 4
                ? self::buildCmapFormat4($glyphIdByCodePoint)
                : self::buildCmapFormat12($glyphIdByCodePoint);
            $subtables[] = ['encodingId' => $format === 4 ? 1 : 10, 'offset' => $offset, 'data' => $data];
            $offset += strlen($data);
        }

        $table = self::packUInt16(0) . self::packUInt16(count($subtables));

        foreach ($subtables as $subtable) {
            $table .= self::packUInt16(3) . self::packUInt16($subtable['encodingId']) . self::packUInt32($subtable['offset']);
        }

        foreach ($subtables as $subtable) {
            $table .= $subtable['data'];
        }

        return $table;
    }

    /**
     * Consecutive code points share one segment. The segment is addressed through its idDelta when the glyph
     * ids follow the code points and through a glyph array otherwise, so both forms of the format occur.
     *
     * @param array<int, int> $glyphIdByCodePoint
     */
    private static function buildCmapFormat4(array $glyphIdByCodePoint): string
    {
        $runs = [];
        $run = null;

        foreach (array_keys($glyphIdByCodePoint) as $codePoint) {
            if ($codePoint > 0xFFFF) {
                continue;
            }

            if ($run !== null && $run[count($run) - 1] === $codePoint - 1) {
                $run[] = $codePoint;

                continue;
            }

            if ($run !== null) {
                $runs[] = $run;
            }

            $run = [$codePoint];
        }

        if ($run !== null) {
            $runs[] = $run;
        }

        $segments = [];

        foreach ($runs as $run) {
            $followsCodePoints = true;

            foreach ($run as $index => $codePoint) {
                if ($glyphIdByCodePoint[$codePoint] !== $glyphIdByCodePoint[$run[0]] + $index) {
                    $followsCodePoints = false;

                    break;
                }
            }

            $segments[] = [
                'start' => $run[0],
                'end' => $run[count($run) - 1],
                'idDelta' => $followsCodePoints ? ($glyphIdByCodePoint[$run[0]] - $run[0]) & 0xFFFF : 0,
                'glyphIds' => $followsCodePoints ? [] : array_map(static fn (int $codePoint): int => $glyphIdByCodePoint[$codePoint], $run),
            ];
        }

        $segments[] = ['start' => 0xFFFF, 'end' => 0xFFFF, 'idDelta' => 1, 'glyphIds' => []];
        $segmentCount = count($segments);
        $entrySelector = (int) floor(log($segmentCount, 2));
        $body = self::packUInt16(0)
            . self::packUInt16(2 * $segmentCount)
            . self::packUInt16(2 * (2 ** $entrySelector))
            . self::packUInt16($entrySelector)
            . self::packUInt16((2 * $segmentCount) - (2 * (2 ** $entrySelector)));

        foreach ($segments as $segment) {
            $body .= self::packUInt16($segment['end']);
        }

        $body .= self::packUInt16(0);

        foreach ($segments as $segment) {
            $body .= self::packUInt16($segment['start']);
        }

        foreach ($segments as $segment) {
            $body .= self::packUInt16($segment['idDelta']);
        }

        $glyphArray = '';
        $idRangeOffsets = '';

        foreach ($segments as $index => $segment) {
            $idRangeOffset = $segment['glyphIds'] === []
                ? 0
                : (16 + ($segmentCount * 8) + strlen($glyphArray)) - (16 + ($segmentCount * 6) + ($index * 2));

            $idRangeOffsets .= self::packUInt16($idRangeOffset);

            foreach ($segment['glyphIds'] as $glyphId) {
                $glyphArray .= self::packUInt16($glyphId);
            }
        }

        return self::packUInt16(4)
            . self::packUInt16(strlen($body) + 4 + (2 * $segmentCount) + strlen($glyphArray))
            . $body
            . $idRangeOffsets
            . $glyphArray;
    }

    /**
     * One group per code point, which also reaches code points beyond the BMP.
     *
     * @param array<int, int> $glyphIdByCodePoint
     */
    private static function buildCmapFormat12(array $glyphIdByCodePoint): string
    {
        $groups = '';

        foreach ($glyphIdByCodePoint as $codePoint => $glyphId) {
            $groups .= self::packUInt32($codePoint) . self::packUInt32($codePoint) . self::packUInt32($glyphId);
        }

        return self::packUInt16(12)
            . self::packUInt16(0)
            . self::packUInt32(16 + strlen($groups))
            . self::packUInt32(0)
            . self::packUInt32(count($glyphIdByCodePoint))
            . $groups;
    }

    /**
     * @param array<string, string> $tables
     */
    private static function assembleSfnt(array $tables): string
    {
        ksort($tables);
        $numTables = count($tables);
        $entrySelector = (int) floor(log($numTables, 2));
        $directory = '';
        $body = '';
        $headOffset = null;

        foreach ($tables as $tag => $data) {
            $padded = str_pad($data, (strlen($data) + 3) & ~3, "\0");

            if ($tag === 'head') {
                $headOffset = (12 + (16 * $numTables)) + strlen($body) + 8;
            }

            $directory .= $tag
                . self::packUInt32(self::checksum($padded))
                . self::packUInt32((12 + (16 * $numTables)) + strlen($body))
                . self::packUInt32(strlen($data));
            $body .= $padded;
        }

        if ($headOffset === null) {
            throw new RuntimeException('A font needs a head table.');
        }

        $font = self::SFNT_VERSION
            . self::packUInt16($numTables)
            . self::packUInt16(16 * (2 ** $entrySelector))
            . self::packUInt16($entrySelector)
            . self::packUInt16((16 * $numTables) - (16 * (2 ** $entrySelector)))
            . $directory
            . $body;

        return substr_replace(
            $font,
            self::packUInt32((0xB1B0AFBA - self::checksum($font)) & 0xFFFFFFFF),
            $headOffset,
            4
        );
    }

    private static function checksum(string $data): int
    {
        $data = str_pad($data, (strlen($data) + 3) & ~3, "\0");
        $checksum = 0;

        for ($offset = 0, $length = strlen($data); $offset < $length; $offset += 4) {
            $checksum = ($checksum + (
                (ord($data[$offset]) << 24)
                | (ord($data[$offset + 1]) << 16)
                | (ord($data[$offset + 2]) << 8)
                | ord($data[$offset + 3])
            )) & 0xFFFFFFFF;
        }

        return $checksum;
    }

    private static function packUInt16(int $value): string
    {
        return pack('n', $value & 0xFFFF);
    }

    private static function packInt16(int $value): string
    {
        return pack('n', $value & 0xFFFF);
    }

    private static function packUInt32(int $value): string
    {
        return pack('N', $value & 0xFFFFFFFF);
    }

    private static function packInt32(int $value): string
    {
        return pack('N', $value & 0xFFFFFFFF);
    }
}
