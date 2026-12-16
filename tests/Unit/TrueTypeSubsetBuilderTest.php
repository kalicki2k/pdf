<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Internal\Font\FontAssetCollection;
use Kalle\Pdf\Internal\Font\FontAssetReference;
use Kalle\Pdf\Internal\Font\TrueTypeFontReader;
use Kalle\Pdf\Internal\Font\TrueTypeSubsetBuilder;
use Kalle\Pdf\Internal\Text\FontReference;
use Kalle\Pdf\Internal\Text\TextEncoder;
use Kalle\Pdf\Internal\Text\TextRun;
use Kalle\Pdf\Tests\Support\TrueTypeFixture;
use LogicException;
use PHPUnit\Framework\TestCase;

final class TrueTypeSubsetBuilderTest extends TestCase
{
    /** Advance widths of ten glyphs; glyph 7 measures 600 and glyph 9 measures 700. */
    private const array WIDTHS = [500, 510, 520, 530, 540, 550, 560, 600, 580, 700];

    protected function tearDown(): void
    {
        TrueTypeFixture::removeWrittenFiles();
    }

    public function testSubsetWithoutSupplementaryCodePointsKeepsTheSingleBmpCmapRecord(): void
    {
        $font = TrueTypeFontReader::fromPath(TrueTypeFixture::write('bmp', [0x41 => 7, 0x416 => 9], self::WIDTHS));

        $subset = (new TrueTypeSubsetBuilder())->build($font, [0x416 => 9, 0x41 => 7]);

        $cmap = self::table($subset->data, 'cmap');
        self::assertSame(1, self::readUInt16($cmap, 2));
        self::assertSame(3, self::readUInt16($cmap, 4));
        self::assertSame(1, self::readUInt16($cmap, 6));
        self::assertSame(12, self::readUInt32($cmap, 8));
        self::assertSame(4, self::readUInt16($cmap, 12));
        self::assertSame([0x41 => 1, 0x416 => 2], $subset->glyphIdByCodePoint);
        self::assertSame([500.0, 600.0, 700.0], $subset->widthsByGlyphId);
    }

    public function testSubsetWithSupplementaryCodePointsAddsAFormat12Subtable(): void
    {
        $font = TrueTypeFontReader::fromPath(TrueTypeFixture::write('full', [0x41 => 7, 0x1F600 => 9], self::WIDTHS, 1000, [4, 12]));

        $subset = (new TrueTypeSubsetBuilder())->build($font, [0x1F600 => 9, 0x41 => 7]);

        $cmap = self::table($subset->data, 'cmap');
        self::assertSame(2, self::readUInt16($cmap, 2));
        self::assertSame(3, self::readUInt16($cmap, 4));
        self::assertSame(1, self::readUInt16($cmap, 6));
        self::assertSame(20, self::readUInt32($cmap, 8));
        self::assertSame(4, self::readUInt16($cmap, 20));

        $format12Offset = self::readUInt32($cmap, 16);
        self::assertSame(3, self::readUInt16($cmap, 12));
        self::assertSame(10, self::readUInt16($cmap, 14));
        self::assertSame(12, self::readUInt16($cmap, $format12Offset));
        self::assertSame(2, self::readUInt32($cmap, $format12Offset + 12));
        self::assertSame(0x41, self::readUInt32($cmap, $format12Offset + 16));
        self::assertSame(1, self::readUInt32($cmap, $format12Offset + 24));
        self::assertSame(0x1F600, self::readUInt32($cmap, $format12Offset + 28));
        self::assertSame(2, self::readUInt32($cmap, $format12Offset + 36));
        self::assertSame([0x41 => 1, 0x1F600 => 2], $subset->glyphIdByCodePoint);
    }

    public function testSubsetEncodesTheSameCharactersWithRenumberedGlyphIds(): void
    {
        $font = TrueTypeFontReader::fromPath(TrueTypeFixture::write('stable', [0x41 => 7, 0x1F600 => 9], self::WIDTHS, 1000, [12]));
        $subset = (new TrueTypeSubsetBuilder())->build($font, [0x41 => 7, 0x1F600 => 9]);

        $textRun = new TextRun("A\u{1F600}", FontReference::embedded(new FontAssetReference($font->key)));
        $originalSegment = (new TextEncoder(new FontAssetCollection([$font->key => $font])))->encodeBytes($textRun)[0];
        $subsetSegment = (new TextEncoder(new FontAssetCollection([$subset->key => $subset])))->encodeBytes($textRun)[0];

        self::assertSame(pack('n', 7) . pack('n', 9), $originalSegment->bytes());
        self::assertSame(pack('n', 1) . pack('n', 2), $subsetSegment->bytes());
        self::assertSame([0x41, 0x1F600], $subsetSegment->codePoints());
        self::assertSame($font->underlinePosition, $subset->underlinePosition);
        self::assertSame($font->strikeoutPosition, $subset->strikeoutPosition);
        self::assertSame($font->xHeight, $subset->xHeight);
    }

    public function testSubsetTakesAGlyphOnceForEveryCharacterItShowsAndAddsTheGlyphsOfShaping(): void
    {
        $font = TrueTypeFontReader::fromPath(TrueTypeFixture::write('shaped', [0x41 => 7, 0x66 => 1, 0x69 => 2], self::WIDTHS));

        // Both characters of a ligature are shown by glyph 9, which the subset takes once; glyph 5 is drawn for
        // no character of its own, such as the accent of a character the font lacks.
        $subset = (new TrueTypeSubsetBuilder())->build($font, [0x66 => 9, 0x69 => 9, 0x41 => 7], [5]);

        self::assertSame([0x41 => 1, 0x66 => 2, 0x69 => 2], $subset->glyphIdByCodePoint);
        self::assertSame([500.0, 600.0, 700.0, 550.0], $subset->widthsByGlyphId);
        self::assertSame($font, $subset->shapingFont());
        self::assertSame(1, $subset->glyphIdForShapedGlyph(7));
        self::assertSame(2, $subset->glyphIdForShapedGlyph(9));
        self::assertSame(3, $subset->glyphIdForShapedGlyph(5));

        // A glyph of the source font that the subset lacks has no translation.
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Glyph 6 of font');

        $subset->glyphIdForShapedGlyph(6);
    }

    public function testACharacterTheFontLacksStaysWithoutAGlyphInTheSubset(): void
    {
        // Glyph 0 is part of every subset and is not taken a second time for a character that maps to it.
        $font = TrueTypeFontReader::fromPath(TrueTypeFixture::write('missing', [0x41 => 7], self::WIDTHS));

        $subset = (new TrueTypeSubsetBuilder())->build($font, [0xE9 => 0, 0x41 => 7]);

        self::assertSame([0x41 => 1, 0xE9 => 0], $subset->glyphIdByCodePoint);
        self::assertSame([500.0, 600.0], $subset->widthsByGlyphId);
    }

    private static function table(string $data, string $tag): string
    {
        $numTables = self::readUInt16($data, 4);

        for ($index = 0; $index < $numTables; $index++) {
            $recordOffset = 12 + ($index * 16);

            if (substr($data, $recordOffset, 4) === $tag) {
                return substr($data, self::readUInt32($data, $recordOffset + 8), self::readUInt32($data, $recordOffset + 12));
            }
        }

        self::fail(sprintf('Table "%s" is missing.', $tag));
    }

    private static function readUInt16(string $data, int $offset): int
    {
        $bytes = substr($data, $offset, 2);

        if (strlen($bytes) !== 2) {
            self::fail('Unexpected end of subset font data.');
        }

        return (ord($bytes[0]) << 8) | ord($bytes[1]);
    }

    private static function readUInt32(string $data, int $offset): int
    {
        $bytes = substr($data, $offset, 4);

        if (strlen($bytes) !== 4) {
            self::fail('Unexpected end of subset font data.');
        }

        return (ord($bytes[0]) << 24) | (ord($bytes[1]) << 16) | (ord($bytes[2]) << 8) | ord($bytes[3]);
    }
}
