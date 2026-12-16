<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Exception\InvalidFontException;
use Kalle\Pdf\Exception\UnsupportedFontException;
use Kalle\Pdf\Internal\Font\TrueTypeFontReader;
use Kalle\Pdf\Tests\Support\TrueTypeFixture;
use PHPUnit\Framework\TestCase;

final class TrueTypeFontReaderTest extends TestCase
{
    private const array VERTICAL = [
        'ascent' => 1638,
        'descent' => -410,
        'lineGap' => 100,
        'capHeight' => 1462,
        'xHeight' => 1056,
        'strikeoutPosition' => 512,
        'strikeoutThickness' => 60,
        'underlinePosition' => -180,
        'underlineThickness' => 40,
    ];

    /**
     * A font of 1000 units per em whose three sets of line metrics differ: the typographic ones in its `OS/2`
     * table, those of its `hhea` table and its Windows ones.
     */
    private const array LINES = [
        'ascent' => 750,
        'descent' => -250,
        'lineGap' => 200,
        'capHeight' => 700,
        'xHeight' => 500,
        'strikeoutPosition' => 250,
        'strikeoutThickness' => 40,
        'underlinePosition' => -100,
        'underlineThickness' => 40,
        'hhea' => ['ascent' => 900, 'descent' => -200, 'lineGap' => 0],
        'win' => ['ascent' => 950, 'descent' => 250],
    ];

    protected function tearDown(): void
    {
        TrueTypeFixture::removeWrittenFiles();
    }

    public function testReadsVerticalMetricsAndScalesThemToThousandUnitsPerEm(): void
    {
        $font = TrueTypeFontReader::fromPath(TrueTypeFixture::write('vertical', [0x41 => 1], [500, 600], 2048, [4], self::VERTICAL));

        self::assertSame(800, $font->ascent);
        self::assertSame(-200, $font->descent);
        self::assertSame(49, $font->lineGap);
        self::assertSame(['ascent' => 800, 'descent' => -200, 'lineGap' => 49], $font->typoLineMetrics);
        self::assertSame(['ascent' => 488, 'descent' => -122, 'lineGap' => 0], $font->winLineMetrics);
        self::assertSame(714, $font->capHeight);
        self::assertSame(516, $font->xHeight);
        self::assertSame(-88, $font->underlinePosition);
        self::assertSame(20, $font->underlineThickness);
        self::assertSame(250, $font->strikeoutPosition);
        self::assertSame(29, $font->strikeoutThickness);
    }

    public function testReadsAdvanceWidthsExactlyInThousandthsOfTheEm(): void
    {
        // 600 of 2048 units are 292.96875 thousandths of the em, and 500 are 244.140625.
        $font = TrueTypeFontReader::fromPath(TrueTypeFixture::write('exact', [0x41 => 1], [500, 600], 2048));

        self::assertSame([244.140625, 292.96875], $font->widthsByGlyphId);
        self::assertSame(244.140625, $font->missingWidth);
        self::assertSame(292.96875, $font->widthForGlyphId(1));

        // A glyph the font lacks takes the width of glyph zero.
        self::assertSame(244.140625, $font->widthForGlyphId(99));
    }

    public function testALayoutEngineGivesAFontTheLineMetricsOfItsHheaTable(): void
    {
        $font = TrueTypeFontReader::fromPath(TrueTypeFixture::write('lines', [0x41 => 1], [500], 1000, [4], self::LINES));

        self::assertSame(900, $font->ascent);
        self::assertSame(-200, $font->descent);
        self::assertSame(0, $font->lineGap);
    }

    public function testAFontThatAsksForItsTypographicLineMetricsGetsThem(): void
    {
        $font = TrueTypeFontReader::fromPath(TrueTypeFixture::write('typo', [0x41 => 1], [500], 1000, [4], self::LINES + ['useTypoMetrics' => true]));

        self::assertSame(750, $font->ascent);
        self::assertSame(-250, $font->descent);
        self::assertSame(200, $font->lineGap);
    }

    public function testAFontWhoseHheaTableNamesNoLineGetsItsWindowsLineMetrics(): void
    {
        $font = TrueTypeFontReader::fromPath(TrueTypeFixture::write(
            'win',
            [0x41 => 1],
            [500],
            1000,
            [4],
            ['hhea' => ['ascent' => 0, 'descent' => 0, 'lineGap' => 0]] + self::LINES
        ));

        self::assertSame(950, $font->ascent);
        self::assertSame(-250, $font->descent);
        self::assertSame(0, $font->lineGap);
    }

    public function testASetOfLineMetricsThatNamesNoLineDoesNotCount(): void
    {
        // The font asks for its typographic line metrics, which name no ascent and no descent.
        $font = TrueTypeFontReader::fromPath(TrueTypeFixture::write(
            'empty',
            [0x41 => 1],
            [500],
            1000,
            [4],
            ['ascent' => 0, 'descent' => 0, 'useTypoMetrics' => true] + self::LINES
        ));

        self::assertSame(900, $font->ascent);
        self::assertSame(-200, $font->descent);
    }

    public function testTheThreeSetsOfLineMetricsAreRead(): void
    {
        $font = TrueTypeFontReader::fromPath(TrueTypeFixture::write('sets', [0x41 => 1], [500], 1000, [4], self::LINES));

        self::assertSame(['ascent' => 900, 'descent' => -200, 'lineGap' => 0], $font->hheaLineMetrics);
        self::assertSame(['ascent' => 750, 'descent' => -250, 'lineGap' => 200], $font->typoLineMetrics);

        // The Windows values name no line gap, and their descent is a distance below the baseline.
        self::assertSame(['ascent' => 950, 'descent' => -250, 'lineGap' => 0], $font->winLineMetrics);

        $bare = TrueTypeFontReader::fromPath(TrueTypeFixture::write('bare-lines', [0x41 => 1], [500]));

        self::assertSame(['ascent' => 800, 'descent' => -200, 'lineGap' => 0], $bare->hheaLineMetrics);
        self::assertNull($bare->typoLineMetrics);
        self::assertNull($bare->winLineMetrics);
    }

    public function testSynthesizesDecorationMetricsWhenTheFontDeclaresNone(): void
    {
        $font = TrueTypeFontReader::fromPath(TrueTypeFixture::write('bare', [0x41 => 1], [500, 600]));

        self::assertNull($font->xHeight);
        self::assertSame(-100, $font->underlinePosition);
        self::assertSame(50, $font->underlineThickness);
        self::assertSame(400, $font->strikeoutPosition);
        self::assertSame(50, $font->strikeoutThickness);
    }

    public function testSynthesizesZeroDecorationValuesFromTheXHeight(): void
    {
        $font = TrueTypeFontReader::fromPath(TrueTypeFixture::write(
            'zeros',
            [0x41 => 1],
            [500, 600],
            1000,
            [4],
            ['ascent' => 800, 'descent' => -200, 'lineGap' => 0, 'capHeight' => 700, 'xHeight' => 500,
                'strikeoutPosition' => 0, 'strikeoutThickness' => 0, 'underlinePosition' => 0, 'underlineThickness' => 0]
        ));

        self::assertSame(-100, $font->underlinePosition);
        self::assertSame(50, $font->underlineThickness);
        self::assertSame(250, $font->strikeoutPosition);
        self::assertSame(50, $font->strikeoutThickness);
    }

    public function testFormat12CmapReachesCodePointsBeyondTheBmp(): void
    {
        $mapping = [0x41 => 1, 0x1F600 => 2];

        $fullUnicode = TrueTypeFontReader::fromPath(TrueTypeFixture::write('full', $mapping, [500, 600, 700], 1000, [4, 12]));
        $bmpOnly = TrueTypeFontReader::fromPath(TrueTypeFixture::write('bmp', $mapping, [500, 600, 700], 1000, [4]));

        self::assertSame(2, $fullUnicode->glyphIdForCodePoint(0x1F600));
        self::assertTrue($fullUnicode->supportsCodePoint(0x41));
        self::assertFalse($bmpOnly->supportsCodePoint(0x1F600));
    }

    public function testFontWithoutUnicodeCmapIsRejected(): void
    {
        $this->expectException(UnsupportedFontException::class);

        TrueTypeFontReader::fromPath(TrueTypeFixture::write('empty', [], [500], 1000, []));
    }

    public function testFormat4SegmentsAddressedThroughAGlyphArrayAreRead(): void
    {
        // The three consecutive code points map to glyph ids that do not follow them, so the fixture
        // addresses the segment through its glyph array instead of its idDelta.
        $font = TrueTypeFontReader::fromPath(TrueTypeFixture::write('array', [0x41 => 3, 0x42 => 9, 0x44 => 4], self::widths(10)));

        self::assertSame([0x41 => 3, 0x42 => 9, 0x44 => 4], $font->glyphIdByCodePoint);
        self::assertFalse($font->supportsCodePoint(0x43));
    }

    /**
     * @param positive-int $count
     *
     * @return list<int>
     */
    private static function widths(int $count): array
    {
        return array_fill(0, $count, 600);
    }

    public function testInvalidFormat12CharacterRangeIsRejected(): void
    {
        $path = TrueTypeFixture::write('broken', [0x41 => 1], [500, 600], 1000, [12]);
        $data = file_get_contents($path);

        if ($data === false) {
            self::fail('The fixture font could not be read back.');
        }

        $tableDirectory = self::readTableDirectory($data);
        $cmapOffset = $tableDirectory['cmap']['offset'];
        // One encoding record precedes the subtable; the first group ends at its fifth byte.
        $firstGroupEndOffset = $cmapOffset + 12 + 16 + 4;
        file_put_contents($path, substr_replace($data, "\xFF\xFF\xFF\xFF", $firstGroupEndOffset, 4));

        $this->expectException(InvalidFontException::class);
        $this->expectExceptionMessage('U+41..U+FFFFFFFF');

        TrueTypeFontReader::fromPath($path);
    }

    /**
     * @return array<string, array{offset:int, length:int}>
     */
    private static function readTableDirectory(string $data): array
    {
        $tables = [];
        $numTables = self::readUInt16($data, 4);

        for ($index = 0; $index < $numTables; $index++) {
            $recordOffset = 12 + ($index * 16);
            $tables[substr($data, $recordOffset, 4)] = [
                'offset' => self::readUInt32($data, $recordOffset + 8),
                'length' => self::readUInt32($data, $recordOffset + 12),
            ];
        }

        return $tables;
    }

    private static function readUInt16(string $data, int $offset): int
    {
        $bytes = substr($data, $offset, 2);

        if (strlen($bytes) !== 2) {
            self::fail('Unexpected end of fixture font data.');
        }

        return (ord($bytes[0]) << 8) | ord($bytes[1]);
    }

    private static function readUInt32(string $data, int $offset): int
    {
        $bytes = substr($data, $offset, 4);

        if (strlen($bytes) !== 4) {
            self::fail('Unexpected end of fixture font data.');
        }

        return (ord($bytes[0]) << 24) | (ord($bytes[1]) << 16) | (ord($bytes[2]) << 8) | ord($bytes[3]);
    }
}
