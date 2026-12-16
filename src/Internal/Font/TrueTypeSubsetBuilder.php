<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\Exception\InvalidFontException;
use Kalle\Pdf\Exception\UnsupportedFontException;

final class TrueTypeSubsetBuilder
{
    /**
     * @param array<int, int> $originalGlyphIdByCodePoint the glyphs that were drawn for the code points of the text
     * @param list<int> $additionalOriginalGlyphIds drawn glyphs that no code point of their own maps to, such as ligatures
     */
    public function build(
        TrueTypeFontAsset $font,
        array $originalGlyphIdByCodePoint,
        array $additionalOriginalGlyphIds = []
    ): TrueTypeFontAsset {
        if ($originalGlyphIdByCodePoint === []) {
            return $font;
        }

        ksort($originalGlyphIdByCodePoint);
        $additionalOriginalGlyphIds = array_values(array_unique($additionalOriginalGlyphIds));
        sort($additionalOriginalGlyphIds);
        $source = $this->parseSourceFont($font->data);
        $mappedOriginalGlyphIds = array_values($originalGlyphIdByCodePoint);
        $requiredOriginalGlyphIds = $this->collectRequiredGlyphIds(
            $source,
            array_values(array_unique(array_merge([0], $mappedOriginalGlyphIds, $additionalOriginalGlyphIds)))
        );
        $records = [
            ['originalGlyphId' => 0],
        ];
        $canonicalSubsetGlyphIdByOriginalGlyphId = [0 => 0];
        $subsetGlyphIdByCodePoint = [];

        // Several characters may be shown by one glyph, such as both characters of a ligature or a space and a
        // no-break space; the glyph is taken into the subset once.
        foreach ($originalGlyphIdByCodePoint as $codePoint => $originalGlyphId) {
            if (!isset($canonicalSubsetGlyphIdByOriginalGlyphId[$originalGlyphId])) {
                $canonicalSubsetGlyphIdByOriginalGlyphId[$originalGlyphId] = count($records);
                $records[] = ['originalGlyphId' => $originalGlyphId];
            }

            $subsetGlyphIdByCodePoint[$codePoint] = $canonicalSubsetGlyphIdByOriginalGlyphId[$originalGlyphId];
        }

        foreach ($additionalOriginalGlyphIds as $originalGlyphId) {
            if (isset($canonicalSubsetGlyphIdByOriginalGlyphId[$originalGlyphId])) {
                continue;
            }

            $canonicalSubsetGlyphIdByOriginalGlyphId[$originalGlyphId] = count($records);
            $records[] = ['originalGlyphId' => $originalGlyphId];
        }

        // The components of composite glyphs are reachable only through the glyphs that reference them.
        $componentOnlyGlyphIds = array_values(array_diff(
            array_keys($requiredOriginalGlyphIds),
            array_keys($canonicalSubsetGlyphIdByOriginalGlyphId)
        ));
        sort($componentOnlyGlyphIds);

        foreach ($componentOnlyGlyphIds as $originalGlyphId) {
            $canonicalSubsetGlyphIdByOriginalGlyphId[$originalGlyphId] = count($records);
            $records[] = ['originalGlyphId' => $originalGlyphId];
        }

        $subsetWidthsByGlyphId = [];
        $subsetGlyf = '';
        $subsetLocaOffsets = [0];

        foreach ($records as $subsetGlyphId => $record) {
            $originalGlyphId = $record['originalGlyphId'];
            $glyphData = $this->glyphData($source, $originalGlyphId);

            if ($glyphData !== '' && $this->isCompositeGlyph($glyphData)) {
                $glyphData = $this->rewriteCompositeGlyphReferences($glyphData, $canonicalSubsetGlyphIdByOriginalGlyphId);
            }

            $subsetWidthsByGlyphId[$subsetGlyphId] = $font->widthForGlyphId($originalGlyphId);
            $subsetGlyf .= $glyphData;
            $subsetLocaOffsets[] = strlen($subsetGlyf);
        }

        $subsetFontData = $this->buildSubsetFontProgram(
            $source,
            $records,
            $subsetGlyf,
            $subsetLocaOffsets,
            $subsetGlyphIdByCodePoint
        );

        return new TrueTypeFontAsset(
            key: $font->key,
            path: $font->path,
            data: $subsetFontData,
            postScriptName: $this->subsetPostScriptName($font, $originalGlyphIdByCodePoint, $additionalOriginalGlyphIds),
            fontBBox: $font->fontBBox,
            ascent: $font->ascent,
            descent: $font->descent,
            capHeight: $font->capHeight,
            lineGap: $font->lineGap,
            hheaLineMetrics: $font->hheaLineMetrics,
            typoLineMetrics: $font->typoLineMetrics,
            winLineMetrics: $font->winLineMetrics,
            xHeight: $font->xHeight,
            underlinePosition: $font->underlinePosition,
            underlineThickness: $font->underlineThickness,
            strikeoutPosition: $font->strikeoutPosition,
            strikeoutThickness: $font->strikeoutThickness,
            italicAngle: $font->italicAngle,
            flags: $font->flags,
            stemV: $font->stemV,
            missingWidth: $subsetWidthsByGlyphId[0] ?? $font->missingWidth,
            widthsByGlyphId: array_values($subsetWidthsByGlyphId),
            glyphIdByCodePoint: $subsetGlyphIdByCodePoint,
            shapingSource: $font,
            subsetGlyphIdByOriginalGlyphId: $canonicalSubsetGlyphIdByOriginalGlyphId,
            characterRanges: $font->characterRanges
        );
    }

    /**
     * @return array{
     *     sfntVersion:string,
     *     data:string,
     *     tables:array<string, array{offset:int, length:int}>,
     *     numGlyphs:int,
     *     advanceWidths:list<int>,
     *     leftSideBearings:list<int>,
     *     locaOffsets:list<int>
     * }
     */
    private function parseSourceFont(string $data): array
    {
        $tables = $this->parseTableDirectory($data);
        $sfntVersion = substr($data, 0, 4);
        $numberOfHMetrics = $this->readUInt16($data, $this->requiredTable($tables, 'hhea')['offset'] + 34);
        $numGlyphs = $this->readUInt16($data, $this->requiredTable($tables, 'maxp')['offset'] + 4);
        $indexToLocFormat = $this->readInt16($data, $this->requiredTable($tables, 'head')['offset'] + 50);
        [$advanceWidths, $leftSideBearings] = $this->readHorizontalMetrics($data, $tables, $numberOfHMetrics, $numGlyphs);
        $locaOffsets = $this->readLocaOffsets($data, $tables, $numGlyphs, $indexToLocFormat);

        return [
            'sfntVersion' => $sfntVersion,
            'data' => $data,
            'tables' => $tables,
            'numGlyphs' => $numGlyphs,
            'advanceWidths' => $advanceWidths,
            'leftSideBearings' => $leftSideBearings,
            'locaOffsets' => $locaOffsets,
        ];
    }

    /**
     * @param array{
     *     data:string,
     *     tables:array<string, array{offset:int, length:int}>,
     *     locaOffsets:list<int>
     * } $source
     * @param list<int> $initialGlyphIds
     *
     * @return array<int, true>
     */
    private function collectRequiredGlyphIds(array $source, array $initialGlyphIds): array
    {
        $required = [];
        $pendingGlyphIds = $initialGlyphIds;
        sort($pendingGlyphIds);

        while ($pendingGlyphIds !== []) {
            $originalGlyphId = array_shift($pendingGlyphIds);

            if (isset($required[$originalGlyphId])) {
                continue;
            }

            $required[$originalGlyphId] = true;
            $glyphData = $this->glyphData($source, $originalGlyphId);

            if ($glyphData === '' || !$this->isCompositeGlyph($glyphData)) {
                continue;
            }

            $componentGlyphIds = $this->readCompositeComponentGlyphIds($glyphData);
            sort($componentGlyphIds);

            foreach ($componentGlyphIds as $componentGlyphId) {
                if (!isset($required[$componentGlyphId])) {
                    $pendingGlyphIds[] = $componentGlyphId;
                }
            }
        }

        ksort($required);

        return $required;
    }

    /**
     * @param array{
     *     sfntVersion:string,
     *     data:string,
     *     tables:array<string, array{offset:int, length:int}>,
     *     advanceWidths:list<int>,
     *     leftSideBearings:list<int>
     * } $source
     * @param list<array{originalGlyphId:int}> $records
     * @param list<int> $subsetLocaOffsets
     * @param array<int, int> $subsetGlyphIdByCodePoint
     */
    private function buildSubsetFontProgram(
        array $source,
        array $records,
        string $subsetGlyf,
        array $subsetLocaOffsets,
        array $subsetGlyphIdByCodePoint
    ): string {
        $tables = [
            'cmap' => $this->buildCmapTable($subsetGlyphIdByCodePoint),
            'glyf' => $subsetGlyf,
            'head' => $this->buildHeadTable($source),
            'hhea' => $this->buildHheaTable($source, count($records)),
            'hmtx' => $this->buildHmtxTable($source, $records),
            'loca' => $this->buildLocaTable($subsetLocaOffsets),
            'maxp' => $this->buildMaxpTable($source, count($records)),
        ];

        foreach (['OS/2', 'cvt ', 'fpgm', 'gasp', 'name', 'post', 'prep'] as $tag) {
            $table = $source['tables'][$tag] ?? null;

            if ($table === null) {
                continue;
            }

            $tables[$tag] = substr($source['data'], $table['offset'], $table['length']);
        }

        return $this->assembleSfnt($source['sfntVersion'], $tables);
    }

    /**
     * @param array{
     *     data:string,
     *     tables:array<string, array{offset:int, length:int}>
     * } $source
     */
    private function buildHeadTable(array $source): string
    {
        $table = $this->requiredTable($source['tables'], 'head');
        $head = substr($source['data'], $table['offset'], $table['length']);
        $head = $this->replaceUInt32($head, 8, 0);

        return $this->replaceInt16($head, 50, 1);
    }

    /**
     * @param array{
     *     data:string,
     *     tables:array<string, array{offset:int, length:int}>
     * } $source
     */
    private function buildHheaTable(array $source, int $numberOfHMetrics): string
    {
        $table = $this->requiredTable($source['tables'], 'hhea');
        $hhea = substr($source['data'], $table['offset'], $table['length']);

        return $this->replaceUInt16($hhea, 34, $numberOfHMetrics);
    }

    /**
     * @param array{
     *     data:string,
     *     tables:array<string, array{offset:int, length:int}>,
     *     advanceWidths:list<int>,
     *     leftSideBearings:list<int>
     * } $source
     * @param list<array{originalGlyphId:int}> $records
     */
    private function buildHmtxTable(array $source, array $records): string
    {
        $metrics = '';

        foreach ($records as $record) {
            $originalGlyphId = $record['originalGlyphId'];
            $metrics .= $this->packUInt16($source['advanceWidths'][$originalGlyphId] ?? 0);
            $metrics .= $this->packInt16($source['leftSideBearings'][$originalGlyphId] ?? 0);
        }

        return $metrics;
    }

    /**
     * @param list<int> $subsetLocaOffsets
     */
    private function buildLocaTable(array $subsetLocaOffsets): string
    {
        $loca = '';

        foreach ($subsetLocaOffsets as $offset) {
            $loca .= $this->packUInt32($offset);
        }

        return $loca;
    }

    /**
     * @param array{
     *     data:string,
     *     tables:array<string, array{offset:int, length:int}>
     * } $source
     */
    private function buildMaxpTable(array $source, int $numGlyphs): string
    {
        $table = $this->requiredTable($source['tables'], 'maxp');
        $maxp = substr($source['data'], $table['offset'], $table['length']);

        return $this->replaceUInt16($maxp, 4, $numGlyphs);
    }

    /**
     * Code points beyond the BMP can only be described by a format 12 subtable, which is added when needed.
     *
     * @param array<int, int> $subsetGlyphIdByCodePoint
     */
    private function buildCmapTable(array $subsetGlyphIdByCodePoint): string
    {
        ksort($subsetGlyphIdByCodePoint);
        $bmpGlyphIdByCodePoint = [];

        foreach ($subsetGlyphIdByCodePoint as $codePoint => $subsetGlyphId) {
            if ($codePoint <= 0xFFFF) {
                $bmpGlyphIdByCodePoint[$codePoint] = $subsetGlyphId;
            }
        }

        $format4Subtable = $this->buildCmapFormat4Subtable($bmpGlyphIdByCodePoint);

        if (count($bmpGlyphIdByCodePoint) === count($subsetGlyphIdByCodePoint)) {
            return $this->packUInt16(0)
                . $this->packUInt16(1)
                . $this->packCmapEncodingRecord(3, 1, 12)
                . $format4Subtable;
        }

        $format4Offset = 20;

        return $this->packUInt16(0)
            . $this->packUInt16(2)
            . $this->packCmapEncodingRecord(3, 1, $format4Offset)
            . $this->packCmapEncodingRecord(3, 10, $format4Offset + strlen($format4Subtable))
            . $format4Subtable
            . $this->buildCmapFormat12Subtable($subsetGlyphIdByCodePoint);
    }

    private function packCmapEncodingRecord(int $platformId, int $encodingId, int $offset): string
    {
        return $this->packUInt16($platformId)
            . $this->packUInt16($encodingId)
            . $this->packUInt32($offset);
    }

    /**
     * @param array<int, int> $bmpGlyphIdByCodePoint
     */
    private function buildCmapFormat4Subtable(array $bmpGlyphIdByCodePoint): string
    {
        $segments = [];

        foreach ($bmpGlyphIdByCodePoint as $codePoint => $subsetGlyphId) {
            $segments[] = [
                'startCode' => $codePoint,
                'endCode' => $codePoint,
                'glyphId' => $subsetGlyphId,
                'sentinel' => false,
            ];
        }

        $segments[] = [
            'startCode' => 0xFFFF,
            'endCode' => 0xFFFF,
            'glyphId' => 0,
            'sentinel' => true,
        ];

        $segCount = count($segments);
        $segCountX2 = $segCount * 2;
        $searchPower = 1;
        $entrySelector = 0;

        while (($searchPower * 2) <= $segCount) {
            $searchPower *= 2;
            $entrySelector++;
        }

        $searchRange = $searchPower * 2;
        $rangeShift = $segCountX2 - $searchRange;
        $endCodes = '';
        $startCodes = '';
        $idDeltas = '';
        $idRangeOffsets = '';
        $glyphIdArray = '';
        $glyphArrayStart = 16 + ($segCount * 8);

        foreach ($segments as $segmentIndex => $segment) {
            $endCodes .= $this->packUInt16($segment['endCode']);
            $startCodes .= $this->packUInt16($segment['startCode']);

            if ($segment['sentinel']) {
                $idDeltas .= $this->packInt16(1);
                $idRangeOffsets .= $this->packUInt16(0);

                continue;
            }

            $idDeltas .= $this->packInt16(0);
            $idRangeOffsetAddress = 16 + ($segCount * 6) + ($segmentIndex * 2);
            $glyphIndexAddress = $glyphArrayStart + strlen($glyphIdArray);
            $idRangeOffsets .= $this->packUInt16($glyphIndexAddress - $idRangeOffsetAddress);
            $glyphIdArray .= $this->packUInt16($segment['glyphId']);
        }

        $subtable = $this->packUInt16(4);
        $subtable .= $this->packUInt16($glyphArrayStart + strlen($glyphIdArray));
        $subtable .= $this->packUInt16(0);
        $subtable .= $this->packUInt16($segCountX2);
        $subtable .= $this->packUInt16($searchRange);
        $subtable .= $this->packUInt16($entrySelector);
        $subtable .= $this->packUInt16($rangeShift);
        $subtable .= $endCodes;
        $subtable .= $this->packUInt16(0);
        $subtable .= $startCodes;
        $subtable .= $idDeltas;
        $subtable .= $idRangeOffsets;
        $subtable .= $glyphIdArray;

        return $subtable;
    }

    /**
     * Consecutive code points with consecutive glyph ids are merged into shared groups.
     *
     * @param array<int, int> $glyphIdByCodePoint
     */
    private function buildCmapFormat12Subtable(array $glyphIdByCodePoint): string
    {
        $groups = '';
        $groupCount = 0;
        $groupStart = null;
        $groupEnd = 0;
        $groupStartGlyphId = 0;

        foreach ($glyphIdByCodePoint as $codePoint => $glyphId) {
            if ($groupStart !== null
                && $codePoint === $groupEnd + 1
                && $glyphId === $groupStartGlyphId + ($codePoint - $groupStart)
            ) {
                $groupEnd = $codePoint;

                continue;
            }

            if ($groupStart !== null) {
                $groups .= $this->packUInt32($groupStart)
                    . $this->packUInt32($groupEnd)
                    . $this->packUInt32($groupStartGlyphId);
                ++$groupCount;
            }

            $groupStart = $codePoint;
            $groupEnd = $codePoint;
            $groupStartGlyphId = $glyphId;
        }

        if ($groupStart !== null) {
            $groups .= $this->packUInt32($groupStart)
                . $this->packUInt32($groupEnd)
                . $this->packUInt32($groupStartGlyphId);
            ++$groupCount;
        }

        return $this->packUInt16(12)
            . $this->packUInt16(0)
            . $this->packUInt32(16 + strlen($groups))
            . $this->packUInt32(0)
            . $this->packUInt32($groupCount)
            . $groups;
    }

    /**
     * @param array<string, string> $tables
     */
    private function assembleSfnt(string $sfntVersion, array $tables): string
    {
        ksort($tables);
        $numTables = count($tables);
        $searchPower = 1;
        $entrySelector = 0;

        while (($searchPower * 2) <= $numTables) {
            $searchPower *= 2;
            $entrySelector++;
        }

        $searchRange = $searchPower * 16;
        $rangeShift = ($numTables * 16) - $searchRange;
        $tableOffset = 12 + ($numTables * 16);
        $directory = '';
        $body = '';
        $headTableOffset = null;

        foreach ($tables as $tag => $tableData) {
            $tableOffset = $this->align4($tableOffset);
            $padding = $tableOffset - (12 + ($numTables * 16) + strlen($body));

            if ($padding > 0) {
                $body .= str_repeat("\0", $padding);
            }

            $tableLength = strlen($tableData);
            $tableChecksum = $this->calculateTableChecksum($tableData);
            $directory .= $tag;
            $directory .= $this->packUInt32($tableChecksum);
            $directory .= $this->packUInt32($tableOffset);
            $directory .= $this->packUInt32($tableLength);

            if ($tag === 'head') {
                $headTableOffset = $tableOffset;
            }

            $body .= $tableData;
            $tableOffset += $tableLength;
        }

        $fontData = $sfntVersion;
        $fontData .= $this->packUInt16($numTables);
        $fontData .= $this->packUInt16($searchRange);
        $fontData .= $this->packUInt16($entrySelector);
        $fontData .= $this->packUInt16($rangeShift);
        $fontData .= $directory;
        $fontData .= $body;

        if ($headTableOffset === null) {
            throw new InvalidFontException('Unable to assemble a subset font without a head table.');
        }

        $fontData = str_pad($fontData, $this->align4(strlen($fontData)), "\0");
        $checksumAdjustment = (0xB1B0AFBA - $this->calculateTableChecksum($fontData)) & 0xFFFFFFFF;

        return $this->replaceUInt32($fontData, $headTableOffset + 8, $checksumAdjustment);
    }

    /**
     * @param array<int, int> $originalGlyphIdByCodePoint
     * @param list<int> $additionalOriginalGlyphIds
     */
    private function subsetPostScriptName(
        TrueTypeFontAsset $font,
        array $originalGlyphIdByCodePoint,
        array $additionalOriginalGlyphIds
    ): string {
        $identity = json_encode($originalGlyphIdByCodePoint, JSON_THROW_ON_ERROR);

        if ($additionalOriginalGlyphIds !== []) {
            $identity .= ':' . implode(',', $additionalOriginalGlyphIds);
        }

        $hash = hash('sha256', $font->key . ':' . $identity, true);
        $prefix = '';

        for ($index = 0; $index < 6; $index++) {
            $prefix .= chr(65 + (ord($hash[$index]) % 26));
        }

        return sprintf('%s+%s', $prefix, $font->postScriptName);
    }

    /**
     * @param array{
     *     data:string,
     *     tables:array<string, array{offset:int, length:int}>,
     *     locaOffsets:list<int>
     * } $source
     */
    private function glyphData(array $source, int $glyphId): string
    {
        $glyfTable = $this->requiredTable($source['tables'], 'glyf');
        $glyphOffset = $source['locaOffsets'][$glyphId] ?? null;
        $nextGlyphOffset = $source['locaOffsets'][$glyphId + 1] ?? null;

        if ($glyphOffset === null || $nextGlyphOffset === null || $nextGlyphOffset < $glyphOffset) {
            throw new InvalidFontException(sprintf('Invalid glyph offsets while subsetting glyph %d.', $glyphId));
        }

        $glyphLength = $nextGlyphOffset - $glyphOffset;

        if ($glyphLength === 0) {
            return '';
        }

        return substr($source['data'], $glyfTable['offset'] + $glyphOffset, $glyphLength);
    }

    private function isCompositeGlyph(string $glyphData): bool
    {
        return strlen($glyphData) >= 2 && $this->readInt16($glyphData, 0) < 0;
    }

    /**
     * @return list<int>
     */
    private function readCompositeComponentGlyphIds(string $glyphData): array
    {
        $glyphIds = [];
        $offset = 10;
        $hasMoreComponents = true;

        while ($hasMoreComponents) {
            $flags = $this->readUInt16($glyphData, $offset);
            $glyphIds[] = $this->readUInt16($glyphData, $offset + 2);
            $offset += 4;
            $offset += ($flags & 0x0001) !== 0 ? 4 : 2;

            if (($flags & 0x0008) !== 0) {
                $offset += 2;
            } elseif (($flags & 0x0040) !== 0) {
                $offset += 4;
            } elseif (($flags & 0x0080) !== 0) {
                $offset += 8;
            }

            $hasMoreComponents = ($flags & 0x0020) !== 0;
        }

        return $glyphIds;
    }

    /**
     * @param array<int, int> $canonicalSubsetGlyphIdByOriginalGlyphId
     */
    private function rewriteCompositeGlyphReferences(string $glyphData, array $canonicalSubsetGlyphIdByOriginalGlyphId): string
    {
        $offset = 10;
        $hasMoreComponents = true;

        while ($hasMoreComponents) {
            $flags = $this->readUInt16($glyphData, $offset);
            $originalGlyphId = $this->readUInt16($glyphData, $offset + 2);
            $subsetGlyphId = $canonicalSubsetGlyphIdByOriginalGlyphId[$originalGlyphId] ?? null;

            if ($subsetGlyphId === null) {
                throw new InvalidFontException(sprintf(
                    'Unable to rewrite composite glyph reference for original glyph %d in the current subset.',
                    $originalGlyphId
                ));
            }

            $glyphData = $this->replaceUInt16($glyphData, $offset + 2, $subsetGlyphId);
            $offset += 4;
            $offset += ($flags & 0x0001) !== 0 ? 4 : 2;

            if (($flags & 0x0008) !== 0) {
                $offset += 2;
            } elseif (($flags & 0x0040) !== 0) {
                $offset += 4;
            } elseif (($flags & 0x0080) !== 0) {
                $offset += 8;
            }

            $hasMoreComponents = ($flags & 0x0020) !== 0;
        }

        return $glyphData;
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
            $tables[$tag] = [
                'offset' => $this->readUInt32($data, $recordOffset + 8),
                'length' => $this->readUInt32($data, $recordOffset + 12),
            ];
        }

        return $tables;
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
            throw new UnsupportedFontException(sprintf('The TrueType font is missing the required "%s" table for subsetting.', $tag));
        }

        return $table;
    }

    /**
     * @param array<string, array{offset:int, length:int}> $tables
     *
     * @return array{0:list<int>,1:list<int>}
     */
    private function readHorizontalMetrics(string $data, array $tables, int $numberOfHMetrics, int $numGlyphs): array
    {
        $table = $this->requiredTable($tables, 'hmtx');
        $offset = $table['offset'];
        $advanceWidths = [];
        $leftSideBearings = [];
        $lastAdvanceWidth = 0;

        for ($glyphId = 0; $glyphId < $numGlyphs; $glyphId++) {
            if ($glyphId < $numberOfHMetrics) {
                $metricOffset = $offset + ($glyphId * 4);
                $lastAdvanceWidth = $this->readUInt16($data, $metricOffset);
                $advanceWidths[$glyphId] = $lastAdvanceWidth;
                $leftSideBearings[$glyphId] = $this->readInt16($data, $metricOffset + 2);

                continue;
            }

            $lsbOffset = $offset + ($numberOfHMetrics * 4) + (($glyphId - $numberOfHMetrics) * 2);
            $advanceWidths[$glyphId] = $lastAdvanceWidth;
            $leftSideBearings[$glyphId] = $this->readInt16($data, $lsbOffset);
        }

        return [array_values($advanceWidths), array_values($leftSideBearings)];
    }

    /**
     * @param array<string, array{offset:int, length:int}> $tables
     *
     * @return list<int>
     */
    private function readLocaOffsets(string $data, array $tables, int $numGlyphs, int $indexToLocFormat): array
    {
        $table = $this->requiredTable($tables, 'loca');
        $offset = $table['offset'];
        $locaOffsets = [];

        for ($glyphId = 0; $glyphId <= $numGlyphs; $glyphId++) {
            $locaOffsets[$glyphId] = $indexToLocFormat === 0
                ? $this->readUInt16($data, $offset + ($glyphId * 2)) * 2
                : $this->readUInt32($data, $offset + ($glyphId * 4));
        }

        return array_values($locaOffsets);
    }

    private function calculateTableChecksum(string $data): int
    {
        $data = str_pad($data, $this->align4(strlen($data)), "\0");
        $checksum = 0;

        for ($offset = 0, $length = strlen($data); $offset < $length; $offset += 4) {
            $checksum = ($checksum + $this->readUInt32($data, $offset)) & 0xFFFFFFFF;
        }

        return $checksum;
    }

    private function align4(int $value): int
    {
        return ($value + 3) & ~3;
    }

    private function replaceUInt16(string $data, int $offset, int $value): string
    {
        return substr_replace($data, $this->packUInt16($value), $offset, 2);
    }

    private function replaceInt16(string $data, int $offset, int $value): string
    {
        return substr_replace($data, $this->packInt16($value), $offset, 2);
    }

    private function replaceUInt32(string $data, int $offset, int $value): string
    {
        return substr_replace($data, $this->packUInt32($value), $offset, 4);
    }

    private function packUInt16(int $value): string
    {
        return pack('n', $value & 0xFFFF);
    }

    private function packInt16(int $value): string
    {
        return pack('n', $value & 0xFFFF);
    }

    private function packUInt32(int $value): string
    {
        return pack('N', $value & 0xFFFFFFFF);
    }

    private function readUInt16(string $data, int $offset): int
    {
        $bytes = substr($data, $offset, 2);

        if (strlen($bytes) !== 2) {
            throw new InvalidFontException('Unexpected end of TrueType data while reading an unsigned 16-bit integer.');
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
            throw new InvalidFontException('Unexpected end of TrueType data while reading an unsigned 32-bit integer.');
        }

        return (ord($bytes[0]) << 24)
            | (ord($bytes[1]) << 16)
            | (ord($bytes[2]) << 8)
            | ord($bytes[3]);
    }
}
