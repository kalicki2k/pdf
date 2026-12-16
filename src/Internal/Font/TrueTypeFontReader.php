<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\Exception\InvalidFontException;
use Kalle\Pdf\Exception\UnsupportedFontException;

final class TrueTypeFontReader
{
    /**
     * @param array<string, float> $axisValues the value on each axis of a variable font, by tag, see {@see fromData()}
     */
    public static function fromPath(string $path, ?CharacterRanges $characterRanges = null, array $axisValues = []): TrueTypeFontAsset
    {
        $resolvedPath = realpath($path);

        if ($resolvedPath === false || !is_file($resolvedPath)) {
            throw new InvalidFontException(sprintf('Font file not found: "%s".', $path));
        }

        $data = file_get_contents($resolvedPath);

        if ($data === false) {
            throw new InvalidFontException(sprintf('Unable to read font file: "%s".', $resolvedPath));
        }

        return self::fromData($resolvedPath, $data, $characterRanges, $axisValues);
    }

    /**
     * Reads a font whose file is already in memory, which spares reading it again for every instance of a
     * variable font.
     *
     * A variable font is registered with the value on each of its axes; the font that comes out stands at that
     * location, as a browser shows it with these settings: its advances, metrics and outlines carry the
     * variation, and its layout is the one that applies there. Without values it is its default instance.
     *
     * @param array<string, float> $axisValues the value on each axis in the units of the font, by tag, such as `['wght' => 700.0, 'opsz' => 10.6667]`; an axis without a value stands at its default, and a value beyond the range of its axis is limited to it
     *
     * @throws InvalidFontException
     * @throws UnsupportedFontException
     */
    public static function fromData(string $path, string $data, ?CharacterRanges $characterRanges = null, array $axisValues = []): TrueTypeFontAsset
    {
        return (new self())->parse($path, $data, $characterRanges, $axisValues);
    }

    /**
     * @param array<string, float> $axisValues the value on each axis, by tag
     */
    private function parse(string $path, string $data, ?CharacterRanges $characterRanges, array $axisValues): TrueTypeFontAsset
    {
        $sfntVersion = substr($data, 0, 4);

        if ($sfntVersion === 'OTTO') {
            throw new UnsupportedFontException('OpenType CFF fonts are not supported yet. Register a TrueType .ttf font instead.');
        }

        if ($sfntVersion === 'ttcf') {
            throw new UnsupportedFontException('TrueType collections are not supported yet. Register a single TrueType .ttf font instead.');
        }

        if ($sfntVersion !== "\x00\x01\x00\x00" && $sfntVersion !== 'true') {
            throw new UnsupportedFontException('Unsupported font format. Only TrueType .ttf fonts are supported in this alpha.');
        }

        $tables = $this->parseTableDirectory($data);
        $head = $this->readHeadTable($data, $tables);
        $hhea = $this->readHheaTable($data, $tables);
        $maxp = $this->readMaxpTable($data, $tables);
        $widths = $this->readAdvanceWidths($data, $tables, $hhea['numberOfHMetrics'], $maxp['numGlyphs']);
        $cmap = $this->readCmap($data, $tables);
        $post = $this->readPostTable($data, $tables);
        $os2 = $this->readOs2Table($data, $tables);
        $unitsPerEm = $head['unitsPerEm'];
        $instance = $this->instance(OpenTypeReader::forFont($data), $axisValues, $unitsPerEm);
        $post = $this->varied($post, $instance, ['underlinePosition' => 'undo', 'underlineThickness' => 'unds']);
        $os2 = $os2 === null ? null : $this->varied($os2, $instance, [
            'typoAscent' => 'hasc',
            'typoDescent' => 'hdsc',
            'typoLineGap' => 'hlgp',
            'winAscent' => 'hcla',
            'winDescent' => 'hcld',
            'xHeight' => 'xhgt',
            'capHeight' => 'cpht',
            'strikeoutSize' => 'strs',
            'strikeoutPosition' => 'stro',
        ]);

        // The widths stay exact: text is measured and drawn with them, and a PDF carries them as they are.
        $widthsByGlyphId = array_map(
            static fn (int $width): float => FontUnits::inThousandths($width, $unitsPerEm),
            $widths
        );
        // The widths of an instance are worked out glyph by glyph, for those a text shows.
        $missingWidth = $instance?->width(0) ?? ($widthsByGlyphId[0] ?? 0.0);
        $widthsByGlyphId = $instance === null ? $widthsByGlyphId : [];
        $glyphIdByCodePoint = $cmap['format'] === 12
            ? $this->buildGlyphIdMapFromGroups($data, $cmap['groupsOffset'], $cmap['numGroups'])
            : $this->buildGlyphIdMapFromSegments($data, $cmap);

        if ($characterRanges !== null) {
            // A character outside the ranges is as little in the font as one without a glyph, so that the text
            // goes on to the font that shows it.
            $glyphIdByCodePoint = array_filter(
                $glyphIdByCodePoint,
                static fn (int $glyphId, int $codePoint): bool => $characterRanges->contains($codePoint),
                ARRAY_FILTER_USE_BOTH
            );
        }

        $postScriptName = $this->readPostScriptName($data, $tables, pathinfo($path, PATHINFO_FILENAME));
        $flags = 32;

        if ($post['isFixedPitch']) {
            $flags |= 1;
        }

        if ($post['italicAngle'] !== 0.0 || ($head['macStyle'] & 0b10) !== 0) {
            $flags |= 64;
        }

        $hheaLine = [
            'ascent' => $this->scaleMetric($hhea['ascent'], $unitsPerEm),
            'descent' => $this->scaleMetric($hhea['descent'], $unitsPerEm),
            'lineGap' => $this->scaleMetric($hhea['lineGap'], $unitsPerEm),
        ];
        $typoLine = $os2 === null ? null : [
            'ascent' => $this->scaleMetric($os2['typoAscent'], $unitsPerEm),
            'descent' => $this->scaleMetric($os2['typoDescent'], $unitsPerEm),
            'lineGap' => $this->scaleMetric($os2['typoLineGap'], $unitsPerEm),
        ];
        $winLine = $os2 === null ? null : [
            'ascent' => $this->scaleMetric($os2['winAscent'], $unitsPerEm),
            'descent' => -$this->scaleMetric($os2['winDescent'], $unitsPerEm),
            'lineGap' => 0,
        ];
        $line = self::lineMetrics($hheaLine, $typoLine, $winLine, $os2['useTypoMetrics'] ?? false);
        $weightClass = $instance?->axisValue('wght') ?? $os2['weightClass'] ?? 400;

        if ($instance !== null && $line !== $typoLine) {
            // A rasterizer takes the line metrics of the `hhea` table, or of a set that `hhea` names neither,
            // and moves them by the deltas that the font states for its typographic ones.
            $line = [
                'ascent' => $line['ascent'] + $this->scaleMetric($instance->metricDelta('hasc'), $unitsPerEm),
                'descent' => $line['descent'] + $this->scaleMetric($instance->metricDelta('hdsc'), $unitsPerEm),
                'lineGap' => $line['lineGap'] + $this->scaleMetric($instance->metricDelta('hlgp'), $unitsPerEm),
            ];
        }
        $capHeight = isset($os2['capHeight']) ? $this->scaleMetric($os2['capHeight'], $unitsPerEm) : ($typoLine ?? $hheaLine)['ascent'];
        $fontBBox = [
            $this->scaleMetric($head['xMin'], $unitsPerEm),
            $this->scaleMetric($head['yMin'], $unitsPerEm),
            $this->scaleMetric($head['xMax'], $unitsPerEm),
            $this->scaleMetric($head['yMax'], $unitsPerEm),
        ];
        $stemV = max(80, (int) round($weightClass / 5));
        $xHeight = isset($os2['xHeight']) ? $this->scaleMetric($os2['xHeight'], $unitsPerEm) : null;
        $underlineThickness = ($post['underlineThickness'] ?? 0) > 0
            ? $this->scaleMetric($post['underlineThickness'], $unitsPerEm)
            : 50;
        $underlinePosition = ($post['underlinePosition'] ?? 0) < 0
            ? $this->scaleMetric($post['underlinePosition'], $unitsPerEm)
            : -100;
        $strikeoutThickness = ($os2['strikeoutSize'] ?? 0) > 0
            ? $this->scaleMetric($os2['strikeoutSize'], $unitsPerEm)
            : $underlineThickness;
        $strikeoutPosition = ($os2['strikeoutPosition'] ?? 0) > 0
            ? $this->scaleMetric($os2['strikeoutPosition'], $unitsPerEm)
            : intdiv($xHeight ?? $capHeight, 2);

        return new TrueTypeFontAsset(
            // The same file under other ranges shows other characters, and at another location of its axes it
            // is another font.
            key: hash('sha256', $data)
                . ($characterRanges === null ? '' : '.' . $characterRanges->key())
                . ($instance === null ? '' : '.' . $instance->location()->key()),
            path: $path,
            data: $data,
            postScriptName: $postScriptName . ($instance?->location()->suffix() ?? ''),
            fontBBox: $fontBBox,
            ascent: $line['ascent'],
            descent: $line['descent'],
            capHeight: $capHeight,
            lineGap: $line['lineGap'],
            hheaLineMetrics: $hheaLine,
            typoLineMetrics: $typoLine,
            winLineMetrics: $winLine,
            xHeight: $xHeight,
            underlinePosition: $underlinePosition,
            underlineThickness: $underlineThickness,
            strikeoutPosition: $strikeoutPosition,
            strikeoutThickness: $strikeoutThickness,
            italicAngle: $post['italicAngle'],
            flags: $flags,
            stemV: $stemV,
            missingWidth: $missingWidth,
            widthsByGlyphId: $widthsByGlyphId,
            glyphCount: $maxp['numGlyphs'],
            glyphIdByCodePoint: $glyphIdByCodePoint,
            characterRanges: $characterRanges,
            instance: $instance
        );
    }

    /**
     * The font at the location that the values name, or null when it stands at its default instance, which is
     * the font as it is.
     *
     * @param array<string, float> $axisValues
     */
    private function instance(OpenTypeReader $reader, array $axisValues, int $unitsPerEm): ?FontInstance
    {
        if ($axisValues === []) {
            return null;
        }

        $axes = VariationAxes::load($reader);

        if ($axes === null) {
            throw new UnsupportedFontException('The font is not a variable font and has no axes to set a value on.');
        }

        foreach (array_keys($axisValues) as $tag) {
            if (!$axes->has((string) $tag)) {
                throw new InvalidFontException(sprintf('The font has no variation axis "%s".', $tag));
            }
        }

        $location = $axes->locate($axisValues);

        return $location->isDefault() ? null : FontInstance::load($reader, $location, count($axes->describe()), $unitsPerEm);
    }

    /**
     * The values a table states with the deltas added that the `MVAR` table gives them at the location, each
     * kept in the 16 bits the table holds it in.
     *
     * @template T of array<string, mixed>
     *
     * @param T $values
     * @param array<string, string> $tags the tag of the `MVAR` entry of each value, by its name
     *
     * @return T
     */
    private function varied(array $values, ?FontInstance $instance, array $tags): array
    {
        if ($instance === null) {
            return $values;
        }

        /** @var array<string, int> $moved the values the location changes */
        $moved = [];

        foreach ($tags as $name => $tag) {
            $value = $values[$name] ?? null;

            if (is_int($value) || is_float($value)) {
                $moved[$name] = ((int) $value + $instance->metricDelta($tag)) & 0xFFFF;
                $moved[$name] = $moved[$name] >= 0x8000 ? $moved[$name] - 0x10000 : $moved[$name];
            }
        }

        /** @var T */
        return array_replace($values, $moved);
    }

    /**
     * @return array<string, array{offset:int, length:int}>
     */
    private function parseTableDirectory(string $data): array
    {
        $numTables = $this->readUInt16($data, 4);
        $tables = [];

        for ($index = 0; $index < $numTables; $index++) {
            $recordOffset = 12 + ($index * 16);
            $tag = substr($data, $recordOffset, 4);
            $offset = $this->readUInt32($data, $recordOffset + 8);
            $length = $this->readUInt32($data, $recordOffset + 12);
            $tables[$tag] = ['offset' => $offset, 'length' => $length];
        }

        return $tables;
    }

    /**
     * @param array<string, array{offset:int, length:int}> $tables
     *
     * @return array{unitsPerEm:int, xMin:int, yMin:int, xMax:int, yMax:int, macStyle:int}
     */
    private function readHeadTable(string $data, array $tables): array
    {
        $table = $this->requiredTable($tables, 'head');
        $offset = $table['offset'];

        return [
            'unitsPerEm' => $this->readUInt16($data, $offset + 18),
            'xMin' => $this->readInt16($data, $offset + 36),
            'yMin' => $this->readInt16($data, $offset + 38),
            'xMax' => $this->readInt16($data, $offset + 40),
            'yMax' => $this->readInt16($data, $offset + 42),
            'macStyle' => $this->readUInt16($data, $offset + 44),
        ];
    }

    /**
     * @param array<string, array{offset:int, length:int}> $tables
     *
     * @return array{ascent:int, descent:int, lineGap:int, numberOfHMetrics:int}
     */
    private function readHheaTable(string $data, array $tables): array
    {
        $table = $this->requiredTable($tables, 'hhea');
        $offset = $table['offset'];

        return [
            'ascent' => $this->readInt16($data, $offset + 4),
            'descent' => $this->readInt16($data, $offset + 6),
            'lineGap' => $this->readInt16($data, $offset + 8),
            'numberOfHMetrics' => $this->readUInt16($data, $offset + 34),
        ];
    }

    /**
     * @param array<string, array{offset:int, length:int}> $tables
     *
     * @return array{numGlyphs:int}
     */
    private function readMaxpTable(string $data, array $tables): array
    {
        $table = $this->requiredTable($tables, 'maxp');

        return [
            'numGlyphs' => $this->readUInt16($data, $table['offset'] + 4),
        ];
    }

    /**
     * @param array<string, array{offset:int, length:int}> $tables
     *
     * @return list<int>
     */
    private function readAdvanceWidths(string $data, array $tables, int $numberOfHMetrics, int $numGlyphs): array
    {
        $table = $this->requiredTable($tables, 'hmtx');
        $offset = $table['offset'];
        $advanceWidths = [];
        $lastAdvanceWidth = 0;

        for ($glyphId = 0; $glyphId < $numGlyphs; $glyphId++) {
            if ($glyphId < $numberOfHMetrics) {
                $metricOffset = $offset + ($glyphId * 4);
                $lastAdvanceWidth = $this->readUInt16($data, $metricOffset);
            }

            $advanceWidths[] = $lastAdvanceWidth;
        }

        return $advanceWidths;
    }

    /**
     * Selects the Unicode cmap: format 12 (full Unicode) is preferred over format 4 (BMP only).
     *
     * @param array<string, array{offset:int, length:int}> $tables
     *
     * @return array{format:int, endCodes:list<int>, startCodes:list<int>, idDeltas:list<int>, idRangeOffsets:list<int>, idRangeOffsetsOffset:int, groupsOffset:int, numGroups:int}
     */
    private function readCmap(string $data, array $tables): array
    {
        $table = $this->requiredTable($tables, 'cmap');
        $offset = $table['offset'];
        $numTables = $this->readUInt16($data, $offset + 2);
        $subtables = [];

        for ($index = 0; $index < $numTables; $index++) {
            $recordOffset = $offset + 4 + ($index * 8);
            $subtables[] = [
                'platformId' => $this->readUInt16($data, $recordOffset),
                'encodingId' => $this->readUInt16($data, $recordOffset + 2),
                'offset' => $offset + $this->readUInt32($data, $recordOffset + 4),
            ];
        }

        $fullUnicodeOffset = $this->findCmapSubtable($data, $subtables, 12);

        if ($fullUnicodeOffset !== null) {
            return [
                'format' => 12,
                'endCodes' => [],
                'startCodes' => [],
                'idDeltas' => [],
                'idRangeOffsets' => [],
                'idRangeOffsetsOffset' => 0,
                'groupsOffset' => $fullUnicodeOffset + 16,
                'numGroups' => $this->readUInt32($data, $fullUnicodeOffset + 12),
            ];
        }

        $selectedOffset = $this->findCmapSubtable($data, $subtables, 4);

        if ($selectedOffset === null) {
            throw new UnsupportedFontException('The TrueType font does not expose a Unicode BMP cmap compatible with the current alpha text scope.');
        }

        $segCount = intdiv($this->readUInt16($data, $selectedOffset + 6), 2);
        $endCodesOffset = $selectedOffset + 14;
        $startCodesOffset = $endCodesOffset + ($segCount * 2) + 2;
        $idDeltasOffset = $startCodesOffset + ($segCount * 2);
        $idRangeOffsetsOffset = $idDeltasOffset + ($segCount * 2);
        $endCodes = [];
        $startCodes = [];
        $idDeltas = [];
        $idRangeOffsets = [];

        for ($index = 0; $index < $segCount; $index++) {
            $endCodes[] = $this->readUInt16($data, $endCodesOffset + ($index * 2));
            $startCodes[] = $this->readUInt16($data, $startCodesOffset + ($index * 2));
            $idDeltas[] = $this->readInt16($data, $idDeltasOffset + ($index * 2));
            $idRangeOffsets[] = $this->readUInt16($data, $idRangeOffsetsOffset + ($index * 2));
        }

        return [
            'format' => 4,
            'endCodes' => $endCodes,
            'startCodes' => $startCodes,
            'idDeltas' => $idDeltas,
            'idRangeOffsets' => $idRangeOffsets,
            'idRangeOffsetsOffset' => $idRangeOffsetsOffset,
            'groupsOffset' => 0,
            'numGroups' => 0,
        ];
    }

    /**
     * Prefers the Windows Unicode record of the requested format and falls back to the platform Unicode record.
     *
     * @param list<array{platformId:int, encodingId:int, offset:int}> $subtables
     */
    private function findCmapSubtable(string $data, array $subtables, int $format): ?int
    {
        $preferredEncodingId = $format === 12 ? 10 : 1;
        $platformUnicodeOffset = null;

        foreach ($subtables as $subtable) {
            if ($this->readUInt16($data, $subtable['offset']) !== $format) {
                continue;
            }

            if ($subtable['platformId'] === 3 && $subtable['encodingId'] === $preferredEncodingId) {
                return $subtable['offset'];
            }

            if ($subtable['platformId'] === 0 && $platformUnicodeOffset === null) {
                $platformUnicodeOffset = $subtable['offset'];
            }
        }

        return $platformUnicodeOffset;
    }

    /**
     * @param array<string, array{offset:int, length:int}> $tables
     *
     * @return array{italicAngle:float, isFixedPitch:bool, underlinePosition?:int, underlineThickness?:int}
     */
    private function readPostTable(string $data, array $tables): array
    {
        if (!isset($tables['post'])) {
            return ['italicAngle' => 0.0, 'isFixedPitch' => false];
        }

        $offset = $tables['post']['offset'];

        return [
            'italicAngle' => $this->readFixed32($data, $offset + 4),
            'underlinePosition' => $this->readInt16($data, $offset + 8),
            'underlineThickness' => $this->readInt16($data, $offset + 10),
            'isFixedPitch' => $this->readUInt32($data, $offset + 12) !== 0,
        ];
    }

    /**
     * @param array<string, array{offset:int, length:int}> $tables
     *
     * @return null|array{weightClass:int, strikeoutSize:int, strikeoutPosition:int, useTypoMetrics:bool, typoAscent:int, typoDescent:int, typoLineGap:int, winAscent:int, winDescent:int, xHeight?:int, capHeight?:int} null when the font has no `OS/2` table
     */
    private function readOs2Table(string $data, array $tables): ?array
    {
        if (!isset($tables['OS/2'])) {
            return null;
        }

        $table = $tables['OS/2'];
        $offset = $table['offset'];
        $length = $table['length'];
        $version = $this->readUInt16($data, $offset);
        $values = [
            'weightClass' => $this->readUInt16($data, $offset + 4),
            'strikeoutSize' => $this->readUInt16($data, $offset + 26),
            'strikeoutPosition' => $this->readUInt16($data, $offset + 28),
            // Bit 7 of the selection flags asks for the line metrics of this table.
            'useTypoMetrics' => ($this->readUInt16($data, $offset + 62) & 0x80) !== 0,
            'typoAscent' => $this->readInt16($data, $offset + 68),
            'typoDescent' => $this->readInt16($data, $offset + 70),
            'typoLineGap' => $this->readInt16($data, $offset + 72),
            'winAscent' => $this->readUInt16($data, $offset + 74),
            'winDescent' => $this->readUInt16($data, $offset + 76),
        ];

        if ($version >= 2 && $length >= 90) {
            $values['xHeight'] = $this->readInt16($data, $offset + 86);
            $values['capHeight'] = $this->readInt16($data, $offset + 88);
        }

        return $values;
    }

    /**
     * The line metrics that count for a font, as layout engines give them: those that the font selects by its
     * `USE_TYPO_METRICS` flag, otherwise those of its `hhea` table, and where `hhea` names neither an ascent
     * nor a descent, the ones it declares for Windows. A set that names neither does not count.
     *
     * @param array{ascent:int, descent:int, lineGap:int} $hhea
     * @param null|array{ascent:int, descent:int, lineGap:int} $typo
     * @param null|array{ascent:int, descent:int, lineGap:int} $win
     *
     * @return array{ascent:int, descent:int, lineGap:int}
     */
    private static function lineMetrics(array $hhea, ?array $typo, ?array $win, bool $useTypo): array
    {
        foreach ($useTypo ? [$typo, $hhea, $win] : [$hhea, $win] as $set) {
            if ($set !== null && ($set['ascent'] !== 0 || $set['descent'] !== 0)) {
                return $set;
            }
        }

        return $hhea;
    }

    /**
     * @param array<string, array{offset:int, length:int}> $tables
     */
    private function readPostScriptName(string $data, array $tables, string $fallback): string
    {
        if (!isset($tables['name'])) {
            return $this->sanitizeFontName($fallback);
        }

        $table = $tables['name'];
        $offset = $table['offset'];
        $count = $this->readUInt16($data, $offset + 2);
        $stringOffset = $offset + $this->readUInt16($data, $offset + 4);
        $candidates = [];

        for ($index = 0; $index < $count; $index++) {
            $recordOffset = $offset + 6 + ($index * 12);
            $platformId = $this->readUInt16($data, $recordOffset);
            $encodingId = $this->readUInt16($data, $recordOffset + 2);
            $languageId = $this->readUInt16($data, $recordOffset + 4);
            $nameId = $this->readUInt16($data, $recordOffset + 6);
            $length = $this->readUInt16($data, $recordOffset + 8);
            $nameOffset = $this->readUInt16($data, $recordOffset + 10);

            if ($nameId !== 6) {
                continue;
            }

            $rawName = substr($data, $stringOffset + $nameOffset, $length);
            $decoded = $this->decodeNameRecord($rawName, $platformId, $encodingId);

            if ($decoded === null) {
                continue;
            }

            $priority = match (true) {
                $platformId === 3 && $languageId === 0x0409 => 0,
                $platformId === 3 => 1,
                $platformId === 0 => 2,
                default => 3,
            };
            $candidates[$priority] = $decoded;
        }

        ksort($candidates);
        $name = array_shift($candidates);

        return $this->sanitizeFontName($name ?? $fallback);
    }

    private function decodeNameRecord(string $rawName, int $platformId, int $encodingId): ?string
    {
        if ($platformId === 3 || $platformId === 0) {
            return mb_convert_encoding($rawName, 'UTF-8', 'UTF-16BE');
        }

        if ($platformId === 1 && $encodingId === 0) {
            return $rawName;
        }

        return null;
    }

    private function sanitizeFontName(string $name): string
    {
        $sanitized = preg_replace('/[^A-Za-z0-9_.-]+/', '-', $name);
        $sanitized = trim((string) $sanitized, '-');

        return $sanitized !== '' ? $sanitized : 'EmbeddedFont';
    }

    /**
     * Expands the segments in table order. A code point is decided by the first segment that contains it,
     * exactly as a lookup for that code point would decide it, without probing all 65536 code points.
     *
     * @param array{endCodes:list<int>, startCodes:list<int>, idDeltas:list<int>, idRangeOffsets:list<int>, idRangeOffsetsOffset:int} $cmap
     *
     * @return array<int, int>
     */
    private function buildGlyphIdMapFromSegments(string $data, array $cmap): array
    {
        $glyphIdByCodePoint = [];
        $segmentCount = count($cmap['endCodes']);

        for ($segmentIndex = 0; $segmentIndex < $segmentCount; $segmentIndex++) {
            for ($codePoint = $cmap['startCodes'][$segmentIndex]; $codePoint <= $cmap['endCodes'][$segmentIndex]; $codePoint++) {
                if (!isset($glyphIdByCodePoint[$codePoint])) {
                    $glyphIdByCodePoint[$codePoint] = $this->segmentGlyphId($data, $codePoint, $cmap, $segmentIndex);
                }
            }
        }

        ksort($glyphIdByCodePoint);

        return array_filter($glyphIdByCodePoint, static fn (int $glyphId): bool => $glyphId !== 0);
    }

    /**
     * Expands the segmented coverage of a format 12 cmap, which also reaches code points beyond the BMP.
     *
     * @throws InvalidFontException
     *
     * @return array<int, int>
     */
    private function buildGlyphIdMapFromGroups(string $data, int $groupsOffset, int $numGroups): array
    {
        $glyphIdByCodePoint = [];

        for ($index = 0; $index < $numGroups; $index++) {
            $groupOffset = $groupsOffset + ($index * 12);
            $startCodePoint = $this->readUInt32($data, $groupOffset);
            $endCodePoint = $this->readUInt32($data, $groupOffset + 4);
            $startGlyphId = $this->readUInt32($data, $groupOffset + 8);

            if ($endCodePoint < $startCodePoint || $endCodePoint > 0x10FFFF) {
                throw new InvalidFontException(sprintf('Invalid character range U+%X..U+%X in the format 12 cmap.', $startCodePoint, $endCodePoint));
            }

            for ($codePoint = $startCodePoint; $codePoint <= $endCodePoint; $codePoint++) {
                $glyphId = $startGlyphId + ($codePoint - $startCodePoint);

                if ($glyphId === 0) {
                    continue;
                }

                $glyphIdByCodePoint[$codePoint] = $glyphId;
            }
        }

        return $glyphIdByCodePoint;
    }

    /**
     * Glyph id of a code point inside the given segment, or 0 when the segment has no glyph for it.
     *
     * @param array{endCodes:list<int>, startCodes:list<int>, idDeltas:list<int>, idRangeOffsets:list<int>, idRangeOffsetsOffset:int} $cmap
     */
    private function segmentGlyphId(string $data, int $codePoint, array $cmap, int $segmentIndex): int
    {
        $idRangeOffset = $cmap['idRangeOffsets'][$segmentIndex];

        if ($idRangeOffset === 0) {
            return ($codePoint + $cmap['idDeltas'][$segmentIndex]) & 0xFFFF;
        }

        $glyphIndexAddress = $cmap['idRangeOffsetsOffset']
            + ($segmentIndex * 2)
            + $idRangeOffset
            + (($codePoint - $cmap['startCodes'][$segmentIndex]) * 2);

        if ($glyphIndexAddress + 2 > strlen($data)) {
            return 0;
        }

        $glyphId = $this->readUInt16($data, $glyphIndexAddress);

        if ($glyphId === 0) {
            return 0;
        }

        return ($glyphId + $cmap['idDeltas'][$segmentIndex]) & 0xFFFF;
    }

    /**
     * @param array<string, array{offset:int, length:int}> $tables
     *
     * @return array{offset:int, length:int}
     */
    private function requiredTable(array $tables, string $tag): array
    {
        $table = $tables[$tag] ?? null;

        if ($table === null) {
            throw new UnsupportedFontException(sprintf('The TrueType font is missing the required "%s" table.', $tag));
        }

        return $table;
    }

    private function readUInt16(string $data, int $offset): int
    {
        $bytes = substr($data, $offset, 2);

        if (strlen($bytes) !== 2) {
            throw new InvalidFontException('Unexpected end of font data while reading an unsigned 16-bit integer.');
        }

        return (ord($bytes[0]) << 8) | ord($bytes[1]);
    }

    private function readInt16(string $data, int $offset): int
    {
        $value = $this->readUInt16($data, $offset);

        return $value >= 0x8000 ? $value - 0x10000 : $value;
    }

    private function readUInt32(string $data, int $offset): int
    {
        $bytes = substr($data, $offset, 4);

        if (strlen($bytes) !== 4) {
            throw new InvalidFontException('Unexpected end of font data while reading an unsigned 32-bit integer.');
        }

        return (ord($bytes[0]) << 24)
            | (ord($bytes[1]) << 16)
            | (ord($bytes[2]) << 8)
            | ord($bytes[3]);
    }

    private function readInt32(string $data, int $offset): int
    {
        $value = $this->readUInt32($data, $offset);

        return $value >= 0x80000000 ? $value - 0x100000000 : $value;
    }

    private function readFixed32(string $data, int $offset): float
    {
        return $this->readInt32($data, $offset) / 65536;
    }

    private function scaleMetric(int $value, int $unitsPerEm): int
    {
        return FontUnits::toThousandths($value, $unitsPerEm);
    }
}
