<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Exception\UnsupportedTextException;
use Kalle\Pdf\Internal\Font\FontAssetStore;
use Kalle\Pdf\Internal\Text\EncodedText;
use Kalle\Pdf\Internal\Text\FontReference;
use Kalle\Pdf\Internal\Text\TextEncoder;
use Kalle\Pdf\Internal\Text\TextRun;
use Kalle\Pdf\Tests\Support\TestFont as Font;
use Kalle\Pdf\Tests\Support\TrueTypeFixture;
use Kalle\Pdf\UnsupportedTextBehavior;
use LogicException;
use PHPUnit\Framework\TestCase;

final class TextEncoderTest extends TestCase
{
    private const string NOTO_MONO = __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';

    protected function tearDown(): void
    {
        TrueTypeFixture::removeWrittenFiles();
    }

    public function testEncodeEscapesPdfLiteralStringCharacters(): void
    {
        $encoder = new TextEncoder();
        $textRun = new TextRun('Value \\ (test)', FontReference::helvetica());

        self::assertSame('Value \\\\ \\(test\\)', $encoder->encode($textRun));
    }

    public function testTextRunCarriesSemanticFontReference(): void
    {
        $textRun = new TextRun('Hello', FontReference::helvetica());

        self::assertSame('Hello', $textRun->text());
        self::assertSame('base:Helvetica', $textRun->font()->key());
        self::assertSame('Helvetica', $textRun->font()->baseFont()->value);
    }

    public function testEncodeRejectsCharactersOutsideCurrentWinAnsiScope(): void
    {
        $encoder = new TextEncoder();
        $textRun = new TextRun('Unsupported 漢', FontReference::helvetica());

        $this->expectException(UnsupportedTextException::class);
        $this->expectExceptionMessage('U+6F22');

        $encoder->encode($textRun);
    }

    public function testEncodeChecksEmbeddedFontAgainstRegisteredAsset(): void
    {
        $store = new FontAssetStore();
        $reference = $store->resolvePath(self::NOTO_MONO);
        $encoder = new TextEncoder($store->snapshot());
        $textRun = new TextRun('Łódź', FontReference::embedded($reference));

        self::assertMatchesRegularExpression('/^[0-9A-F]+$/', $encoder->encode($textRun));
        self::assertCount(1, $encoder->encodeBytes($textRun));
        self::assertSame([321, 243, 100, 378], $encoder->encodeBytes($textRun)[0]->codePoints());
        self::assertTrue($encoder->encodeBytes($textRun)[0]->isHexEncoded());
        self::assertSame(2, $encoder->encodeBytes($textRun)[0]->codeUnitByteLength());
        self::assertSame('ttf:' . $reference->key(), $encoder->encodeBytes($textRun)[0]->font()->key());
    }

    public function testEncodeBytesSharesTheSameValidatedEncodingPath(): void
    {
        $encoder = new TextEncoder();
        $textRun = new TextRun('Measure me', FontReference::helvetica());

        self::assertSame('Measure me', $encoder->encodeBytes($textRun)[0]->bytes());
    }

    public function testEncodeBytesSupportsUtf8TextForEmbeddedFonts(): void
    {
        $store = new FontAssetStore();
        $reference = $store->resolvePath(self::NOTO_MONO);
        $encoder = new TextEncoder($store->snapshot());
        $encoded = $encoder->encodeBytes(new TextRun('Žluť', FontReference::embedded($reference)))[0];

        self::assertSame([381, 108, 117, 357], $encoded->codePoints());
        self::assertSame(2, $encoded->codeUnitByteLength());
        self::assertTrue($encoded->isHexEncoded());
        self::assertCount(4, $encoded->codeUnits());
    }

    public function testEncodeBytesYieldsNoSegmentsForEmptyText(): void
    {
        $encoder = new TextEncoder();

        self::assertSame([], $encoder->encodeBytes(new TextRun('', FontReference::helvetica())));
        self::assertSame('', $encoder->encode(new TextRun('', FontReference::helvetica())));
    }

    public function testFallbackFontOnlyTakesTheCharactersTheSelectedFontLacks(): void
    {
        $store = new FontAssetStore();
        $store->addFallbackFont($store->resolvePath(self::NOTO_MONO));
        $fallbackKey = 'ttf:' . $store->fallbackFonts()[0]->key();
        $encoder = new TextEncoder($store->snapshot());

        $segments = $encoder->encodeBytes(new TextRun('AŁB Ж C', FontReference::helvetica()));

        self::assertCount(5, $segments);
        self::assertSegment($segments[0], 'base:Helvetica', 'A', [0x41]);
        self::assertSegment($segments[1], $fallbackKey, pack('n', 259), [0x141], true);
        self::assertSegment($segments[2], 'base:Helvetica', 'B ', [0x42, 0x20]);
        self::assertSegment($segments[3], $fallbackKey, pack('n', 432), [0x416], true);
        self::assertSegment($segments[4], 'base:Helvetica', ' C', [0x20, 0x43]);
    }

    public function testConsecutiveFallbackCharactersMergeIntoOneSegment(): void
    {
        $store = new FontAssetStore();
        $store->addFallbackFont($store->resolvePath(TrueTypeFixture::write('cyrillic', [0x416 => 1, 0x436 => 2], [500, 600, 600])));
        $fallbackKey = 'ttf:' . $store->fallbackFonts()[0]->key();
        $encoder = new TextEncoder($store->snapshot());

        $segments = $encoder->encodeBytes(new TextRun('ЖжAЖ', FontReference::helvetica()));

        self::assertCount(3, $segments);
        self::assertSegment($segments[0], $fallbackKey, pack('n', 1) . pack('n', 2), [0x416, 0x436], true);
        self::assertSegment($segments[1], 'base:Helvetica', 'A', [0x41]);
        self::assertSegment($segments[2], $fallbackKey, pack('n', 1), [0x416], true);
    }

    public function testFirstFallbackFontThatCoversACharacterWins(): void
    {
        $store = new FontAssetStore();
        $primary = $store->resolvePath(TrueTypeFixture::write('narrow', [0x41 => 1], [500, 600]));
        $first = $store->resolvePath(TrueTypeFixture::write('first', [0x416 => 1], [500, 700]));
        $store->addFallbackFont($first);
        $store->addFallbackFont($store->resolvePath(TrueTypeFixture::write('second', [0x416 => 1], [500, 800])));
        $encoder = new TextEncoder($store->snapshot());

        $segments = $encoder->encodeBytes(new TextRun('Ж', FontReference::embedded($primary)));

        self::assertCount(1, $segments);
        self::assertSegment($segments[0], 'ttf:' . $first->key(), pack('n', 1), [0x416], true);
    }

    public function testRegisteringTheSameFallbackTwiceKeepsTheChainUnique(): void
    {
        $store = new FontAssetStore();
        $reference = $store->resolvePath(self::NOTO_MONO);
        $store->addFallbackFont($reference);
        $store->addFallbackFont($reference);

        self::assertCount(1, $store->fallbackFonts());
    }

    public function testUnsupportedCharacterFailsWhenNoFallbackCoversIt(): void
    {
        $store = new FontAssetStore();
        $store->addFallbackFont($store->resolvePath(self::NOTO_MONO));
        $encoder = new TextEncoder($store->snapshot());

        $this->expectException(UnsupportedTextException::class);
        $this->expectExceptionMessage('Character U+4E2D is not covered by font "Helvetica" or any of the 1 registered fallback fonts.');

        $encoder->encodeBytes(new TextRun('A中B', FontReference::helvetica()));
    }

    public function testUnsupportedCharacterIsReplacedFromTheFallbackFont(): void
    {
        $store = new FontAssetStore();
        $store->addFallbackFont($store->resolvePath(self::NOTO_MONO));
        $store->setUnsupportedTextBehavior(UnsupportedTextBehavior::Replace);
        $fallbackKey = 'ttf:' . $store->fallbackFonts()[0]->key();
        $encoder = new TextEncoder($store->snapshot());

        $segments = $encoder->encodeBytes(new TextRun('A中B', FontReference::helvetica()));

        self::assertCount(3, $segments);
        self::assertSegment($segments[0], 'base:Helvetica', 'A', [0x41]);
        self::assertSegment($segments[1], $fallbackKey, pack('n', 589), [0xFFFD], true);
        self::assertSegment($segments[2], 'base:Helvetica', 'B', [0x42]);
    }

    public function testUnsupportedCharacterIsDroppedWhenNoFontHasTheReplacementCharacter(): void
    {
        $store = new FontAssetStore();
        $store->addFallbackFont($store->resolvePath(TrueTypeFixture::write('narrow', [0x41 => 1], [500, 600])));
        $store->setUnsupportedTextBehavior(UnsupportedTextBehavior::Replace);
        $encoder = new TextEncoder($store->snapshot());

        $segments = $encoder->encodeBytes(new TextRun('A中B', FontReference::helvetica()));

        self::assertCount(1, $segments);
        self::assertSegment($segments[0], 'base:Helvetica', 'AB', [0x41, 0x42]);
    }

    public function testReplacementAlsoWorksWithoutAnyFallbackFont(): void
    {
        $store = new FontAssetStore();
        $notoMono = $store->resolvePath(self::NOTO_MONO);
        $store->setUnsupportedTextBehavior(UnsupportedTextBehavior::Replace);
        $encoder = new TextEncoder($store->snapshot());

        // Helvetica has no U+FFFD, so the character is dropped.
        self::assertSegment(
            $encoder->encodeBytes(new TextRun('A中B', FontReference::helvetica()))[0],
            'base:Helvetica',
            'AB',
            [0x41, 0x42]
        );

        // Noto Mono has U+FFFD and uses it.
        self::assertSegment(
            $encoder->encodeBytes(new TextRun('A中', FontReference::embedded($notoMono)))[0],
            'ttf:' . $notoMono->key(),
            pack('n', 36) . pack('n', 589),
            [0x41, 0xFFFD],
            true
        );
    }

    public function testInvalidUtf8IsRejectedInEveryBehavior(): void
    {
        $store = new FontAssetStore();
        $store->addFallbackFont($store->resolvePath(self::NOTO_MONO));
        $store->setUnsupportedTextBehavior(UnsupportedTextBehavior::Replace);

        $this->expectException(UnsupportedTextException::class);
        $this->expectExceptionMessage('valid UTF-8');

        (new TextEncoder($store->snapshot()))->encodeBytes(new TextRun("A\xB1B", FontReference::helvetica()));
    }

    public function testEmbeddedSelectedFontFallsBackToAnotherEmbeddedFont(): void
    {
        $store = new FontAssetStore();
        $notoMono = $store->resolvePath(self::NOTO_MONO);
        $store->addFallbackFont($store->resolvePath(TrueTypeFixture::write('cjk', [0x4E2D => 1], [500, 700])));
        $encoder = new TextEncoder($store->snapshot());

        $segments = $encoder->encodeBytes(new TextRun('A中B', FontReference::embedded($notoMono)));

        self::assertCount(3, $segments);
        self::assertSegment($segments[0], 'ttf:' . $notoMono->key(), pack('n', 36), [0x41], true);
        self::assertSegment($segments[1], 'ttf:' . $store->fallbackFonts()[0]->key(), pack('n', 1), [0x4E2D], true);
        self::assertSegment($segments[2], 'ttf:' . $notoMono->key(), pack('n', 37), [0x42], true);
    }

    public function testFormat12CmapReachesCodePointsBeyondTheBmp(): void
    {
        $store = new FontAssetStore();
        $emoji = $store->resolvePath(TrueTypeFixture::write('emoji', [0x1F600 => 1, 0x1F601 => 2], [500, 600, 700], 1000, [12]));
        $encoder = new TextEncoder($store->snapshot());

        $segments = $encoder->encodeBytes(new TextRun("\u{1F600}", FontReference::embedded($emoji)));

        self::assertSegment($segments[0], 'ttf:' . $emoji->key(), pack('n', 1), [0x1F600], true);
    }

    public function testEncodeRejectsRunsThatSpanMoreThanOneFont(): void
    {
        $store = new FontAssetStore();
        $store->addFallbackFont($store->resolvePath(self::NOTO_MONO));
        $encoder = new TextEncoder($store->snapshot());

        $this->expectException(LogicException::class);

        $encoder->encode(new TextRun('AŁB', FontReference::helvetica()));
    }

    public function testALigatureOfAnEmbeddedFontIsOneCodeUnitForItsCharacters(): void
    {
        [$encoder, $font] = self::encoderForFont(['GSUB' => Font::substitution(['liga' => ['pair' => Font::ligatures()]])]);

        $segment = $encoder->encodeBytes(new TextRun('fi fi', $font))[0];

        self::assertSame(pack('n3', Font::FI, Font::SPACE, Font::FI), $segment->bytes());
        self::assertSame([0x66, 0x69, 0x20, 0x66, 0x69], $segment->codePoints());
        self::assertSame([[0x66, 0x69], [0x20], [0x66, 0x69]], $segment->codePointsByCodeUnit());
        self::assertFalse($segment->hasAdjustments());
    }

    public function testKerningOfAnEmbeddedFontIsCarriedWithItsCodeUnits(): void
    {
        $kerning = Font::kerning([[Font::A, Font::B, -100]]);
        [$encoder, $font] = self::encoderForFont(['GPOS' => Font::positioning(['kern' => ['pair' => $kerning]])]);

        $segment = $encoder->encodeBytes(new TextRun('AB A', $font))[0];

        self::assertSame(pack('n3', Font::A, Font::B, Font::SPACE) . pack('n', Font::A), $segment->bytes());
        self::assertSame([-100.0, 0.0, 0.0, 0.0], $segment->kerning());
        self::assertSame([0.0, 0.0, 0.0, 0.0], $segment->offsets());
        self::assertTrue($segment->hasAdjustments());

        // A pair that the font does not kern shows as plain text.
        self::assertFalse($encoder->encodeBytes(new TextRun('AC', $font))[0]->hasAdjustments());
    }

    public function testACharacterTheFontLacksIsEncodedAsThePartsItHas(): void
    {
        // The font has e and the acute accent but no é, which it shows as the two of them.
        [$encoder, $font] = self::encoderForFont([], Font::GLYPH_IDS + [0x65 => 20]);

        $segment = $encoder->encodeBytes(new TextRun('é', $font))[0];

        self::assertSame(pack('n2', 20, Font::ACCENT), $segment->bytes());
        self::assertSame([0xE9], $segment->codePoints());
        self::assertSame([[0xE9], []], $segment->codePointsByCodeUnit());
    }

    public function testACharacterThatIsDefaultIgnorableShowsNoCodeUnit(): void
    {
        // The font has the soft hyphen; the kerning of the pair around it still applies.
        $kerning = Font::kerning([[Font::A, Font::B, -100]]);
        $positioning = Font::positioning(['kern' => ['pair' => $kerning]]);
        [$encoder, $font] = self::encoderForFont(['GPOS' => $positioning], Font::GLYPH_IDS + [0xAD => 15]);

        $segment = $encoder->encodeBytes(new TextRun("A\u{00AD}B", $font))[0];

        self::assertSame(pack('n2', Font::A, Font::B), $segment->bytes());
        self::assertSame([0x41, 0x42], $segment->codePoints());
        self::assertSame([-100.0, 0.0], $segment->kerning());

        // The same without a glyph for it, which the encoder resolves character by character.
        [$encoder, $font] = self::encoderForFont(['GPOS' => $positioning]);

        self::assertSame(pack('n2', Font::A, Font::B), $encoder->encodeBytes(new TextRun("A\u{00AD}B", $font))[0]->bytes());

        // A text of such characters alone yields no segment.
        self::assertSame([], $encoder->encodeBytes(new TextRun("\u{200D}\u{FEFF}", $font)));
    }

    public function testACodeUnitStatesWhereItEndsInTheText(): void
    {
        // The soft hyphen shows no glyph, fi is one ligature, and the font lacks é and shows e and the accent,
        // which belongs to the same end as the e.
        [$encoder, $font] = self::encoderForFont(['GSUB' => Font::substitution(['liga' => ['pair' => Font::ligatures()]])], Font::GLYPH_IDS + [0x65 => 20]);

        $segment = $encoder->encodeBytes(new TextRun("A\u{00AD}fié B", $font))[0];

        self::assertSame([1, 5, 7, 7, 8, 9], $segment->textEnds());
    }

    public function testACodeUnitOfAFallbackFontEndsWhereItsCharacterEndsInTheText(): void
    {
        // Helvetica takes A, the soft hyphen of two bytes and B, the fallback font takes Ł of two bytes.
        $store = new FontAssetStore();
        $store->addFallbackFont($store->resolvePath(self::NOTO_MONO));
        $encoder = new TextEncoder($store->snapshot());

        $segments = $encoder->encodeBytes(new TextRun("A\u{00AD}ŁB", FontReference::helvetica()));

        self::assertCount(3, $segments);
        self::assertSame([[1, 3], [5], [6]], array_map(static fn (EncodedText $segment): array => $segment->textEnds(), $segments));
    }

    /**
     * An encoder over a store that knows a font of the test glyphs.
     *
     * @param array<string, string> $tables by tag
     * @param null|array<int, int> $glyphIds by code point
     *
     * @return array{0: TextEncoder, 1: FontReference}
     */
    private static function encoderForFont(array $tables = [], ?array $glyphIds = null): array
    {
        $store = new FontAssetStore();
        $reference = $store->resolvePath(Font::write($tables, $glyphIds));

        return [new TextEncoder($store->snapshot()), FontReference::embedded($reference)];
    }

    /**
     * @param list<int> $codePoints
     */
    private static function assertSegment(EncodedText $segment, string $fontKey, string $bytes, array $codePoints, bool $hexEncoded = false): void
    {
        self::assertSame($fontKey, $segment->font()->key());
        self::assertSame($bytes, $segment->bytes());
        self::assertSame($codePoints, $segment->codePoints());
        self::assertSame($hexEncoded, $segment->isHexEncoded());
    }
}
