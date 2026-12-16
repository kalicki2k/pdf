<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\UnsupportedTextException;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\Font;
use Kalle\Pdf\Internal\Font\CharacterRanges;
use Kalle\Pdf\Internal\Font\FontAssetStore;
use Kalle\Pdf\Internal\Text\EncodedText;
use Kalle\Pdf\Internal\Text\FontReference;
use Kalle\Pdf\Internal\Text\TextEncoder;
use Kalle\Pdf\Internal\Text\TextRun;
use Kalle\Pdf\Tests\Support\TrueTypeFixture;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * How a text finds its fonts, as a browser shapes a text of a font family: a file shows the characters of its
 * ranges alone, and every character with the marks behind it goes to the first font of the chain that shows it.
 */
final class FontChainTest extends TestCase
{
    private const string NOTO_MONO = __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';

    /** A, B, e and a combining acute accent; the font lacks é, which it shows as e and the accent. */
    private const array LATIN = [0x41 => 1, 0x42 => 2, 0x65 => 3, 0x0301 => 4];
    private const array LATIN_WIDTHS = [500, 600, 500, 400, 0];

    /** é as one character, and the accent, which is not shown as a glyph of its own. */
    private const array EXTENDED = [0xE9 => 1, 0x0301 => 2];
    private const array EXTENDED_WIDTHS = [500, 800, 0];

    /** The ranges of Basic Latin, which leave out the combining accent. */
    private const array BASIC_LATIN = [[0x0000, 0x007F]];

    protected function tearDown(): void
    {
        TrueTypeFixture::removeWrittenFiles();
    }

    public function testAFileUnderOtherRangesIsAnotherFont(): void
    {
        $path = TrueTypeFixture::write('latin', self::LATIN, self::LATIN_WIDTHS);
        $store = new FontAssetStore();

        $whole = $store->resolvePath($path);
        $basicLatin = $store->resolvePath($path, CharacterRanges::of(self::BASIC_LATIN));

        self::assertNotSame($whole->key(), $basicLatin->key());
        self::assertSame($basicLatin->key(), $store->resolvePath($path, CharacterRanges::of(self::BASIC_LATIN))->key());
        self::assertSame($whole->key(), $store->resolvePath($path)->key());
        self::assertCount(2, $store->fonts());
        self::assertSame([0x41, 0x42, 0x65], array_keys($store->fontFor($basicLatin)->glyphIdByCodePoint));
        self::assertSame([0x41, 0x42, 0x65, 0x0301], array_keys($store->fontFor($whole)->glyphIdByCodePoint));
    }

    public function testACharacterOutsideTheRangesIsTakenFromTheFallbackFont(): void
    {
        $path = TrueTypeFixture::write('latin', self::LATIN, self::LATIN_WIDTHS);
        $document = new Document();
        $basicLatin = $document->registerFont($path, self::BASIC_LATIN);
        $withMarks = $document->registerFont($path, [[0x0000, 0x007F], [0x0300, 0x036F]]);

        self::assertCount(2, $document->fontAssetStore()->fonts());
        self::assertEqualsWithDelta(6.0, $document->measureTextWidth('A', 10.0, TextOptions::withFont($basicLatin)), 0.0001);

        // The accent of é lies outside Basic Latin, so the font shows nothing of é unless a font takes it.
        self::assertEqualsWithDelta(4.0, $document->measureTextWidth('é', 10.0, TextOptions::withFont($withMarks)), 0.0001);
        self::assertEqualsWithDelta(4.0, $document->measureTextWidth('é', 10.0, TextOptions::withFont($basicLatin)->andFallbackFonts([$withMarks])), 0.0001);

        $this->expectException(UnsupportedTextException::class);
        $this->expectExceptionMessage(self::unsupportedMessage($document, $basicLatin, 0x00E9, 0));

        $document->measureTextWidth('é', 10.0, TextOptions::withFont($basicLatin));
    }

    public function testTheRangesKeepAFontFromShowingACharacterAsItsParts(): void
    {
        $path = TrueTypeFixture::write('latin', self::LATIN, self::LATIN_WIDTHS);
        $store = new FontAssetStore();
        $plainLatin = $store->resolvePath($path);
        $basicLatin = $store->resolvePath($path, CharacterRanges::of(self::BASIC_LATIN));
        $withMarks = $store->resolvePath($path, CharacterRanges::of([[0x0000, 0x007F], [0x0300, 0x036F]]));
        $extended = $store->resolvePath(TrueTypeFixture::write('extended', self::EXTENDED, self::EXTENDED_WIDTHS));
        $encoder = new TextEncoder($store->snapshot());

        // The font lacks é and shows e and the accent.
        $segments = $encoder->encodeBytes(new TextRun('é', FontReference::embedded($plainLatin)));

        self::assertCount(1, $segments);
        self::assertSame(pack('n2', 3, 4), $segments[0]->bytes());
        self::assertSame([[0xE9], []], $segments[0]->codePointsByCodeUnit());

        // The accent lies outside Basic Latin, so the font shows no part of é: the fallback font takes the character.
        $segments = $encoder->encodeBytes(
            new TextRun('é', FontReference::embedded($basicLatin), '', [], [FontReference::embedded($extended)])
        );

        self::assertCount(1, $segments);
        self::assertSegment($segments[0], 'ttf:' . $extended->key(), pack('n', 1), [0xE9]);

        // The font alone cannot show it.
        $this->expectException(UnsupportedTextException::class);

        $encoder->encodeBytes(new TextRun('é', FontReference::embedded($basicLatin)));
    }

    public function testThePartsOfACharacterShowAgainWhereTheRangesHoldThem(): void
    {
        $path = TrueTypeFixture::write('latin', self::LATIN, self::LATIN_WIDTHS);
        $store = new FontAssetStore();
        $withMarks = $store->resolvePath($path, CharacterRanges::of([[0x0000, 0x007F], [0x0300, 0x036F]]));
        $encoder = new TextEncoder($store->snapshot());

        $segments = $encoder->encodeBytes(new TextRun('é', FontReference::embedded($withMarks)));

        self::assertSame(pack('n2', 3, 4), $segments[0]->bytes());
    }

    public function testACharacterWithTheMarksBehindItIsOnePiece(): void
    {
        $store = new FontAssetStore();
        $path = TrueTypeFixture::write('latin', self::LATIN, self::LATIN_WIDTHS);
        $basicLatin = $store->resolvePath($path, CharacterRanges::of(self::BASIC_LATIN));
        $plainLatin = $store->resolvePath($path);
        $extended = $store->resolvePath(TrueTypeFixture::write('extended', self::EXTENDED, self::EXTENDED_WIDTHS));
        $encoder = new TextEncoder($store->snapshot());
        $fallbackFonts = [FontReference::embedded($extended)];

        // The first font shows e but, within its ranges, not the accent behind it. So the character with its
        // mark goes to the fallback font as one piece, which shows it as é.
        $segments = $encoder->encodeBytes(new TextRun("Ae\u{0301}B", FontReference::embedded($basicLatin), '', [], $fallbackFonts));

        self::assertCount(3, $segments);
        self::assertSegment($segments[0], 'ttf:' . $basicLatin->key(), pack('n', 1), [0x41]);
        self::assertSegment($segments[1], 'ttf:' . $extended->key(), pack('n', 1), [0x65, 0x0301]);
        // The character with its mark is one glyph, which belongs to the text up to the end of the mark.
        self::assertSame([4], $segments[1]->textEnds());
        self::assertSegment($segments[2], 'ttf:' . $basicLatin->key(), pack('n', 2), [0x42]);

        // Without the ranges the first font shows both, as e and the accent.
        $segments = $encoder->encodeBytes(new TextRun("Ae\u{0301}B", FontReference::embedded($plainLatin), '', [], $fallbackFonts));

        self::assertCount(1, $segments);
        self::assertSame(pack('n4', 1, 3, 4, 2), $segments[0]->bytes());
    }

    public function testTheFallbackFontsOfTheTextComeBeforeThoseOfTheDocument(): void
    {
        $store = new FontAssetStore();
        $primary = $store->resolvePath(TrueTypeFixture::write('primary', [0x41 => 1], [500, 600]));
        $first = $store->resolvePath(TrueTypeFixture::write('first', [0xE9 => 1], [500, 700]));
        $second = $store->resolvePath(TrueTypeFixture::write('second', [0xE9 => 1], [500, 800]));
        $store->addFallbackFont($second);
        $encoder = new TextEncoder($store->snapshot());

        $segments = $encoder->encodeBytes(new TextRun('é', FontReference::embedded($primary), '', [], [FontReference::embedded($first)]));

        self::assertSegment($segments[0], 'ttf:' . $first->key(), pack('n', 1), [0xE9]);

        // No font of the text has it: the message counts the fallback fonts of the text and of the document.
        try {
            $encoder->encodeBytes(new TextRun('Ж', FontReference::embedded($primary), '', [], [FontReference::embedded($first)]));
            self::fail('A character that no font shows must fail.');
        } catch (UnsupportedTextException $exception) {
            self::assertSame(
                sprintf('Character U+0416 is not covered by font "%s" or any of the 2 registered fallback fonts.', $store->fontFor($primary)->postScriptName),
                $exception->getMessage()
            );
        }
    }

    public function testTheFallbackFontsOfADocumentAreLimitedByTheirRangesToo(): void
    {
        $document = new Document();
        $basicLatin = $document->registerFont(TrueTypeFixture::write('latin', self::LATIN, self::LATIN_WIDTHS), self::BASIC_LATIN);
        $document->registerFallbackFont(TrueTypeFixture::write('extended', self::EXTENDED, self::EXTENDED_WIDTHS), [[0x0000, 0x007F]]);

        // Both fonts leave out the accent, so no font shows é.
        $this->expectException(UnsupportedTextException::class);
        $this->expectExceptionMessage(self::unsupportedMessage($document, $basicLatin, 0x00E9, 1));

        $document->measureTextWidth('é', 10.0, TextOptions::withFont($basicLatin));
    }

    /**
     * The message for a character that no font shows; a font of the test fixtures is named after its file.
     */
    private static function unsupportedMessage(Document $document, Font $font, int $codePoint, int $fallbackFonts): string
    {
        return sprintf(
            'Character U+%04X is not covered by font "%s" or any of the %d registered fallback fonts.',
            $codePoint,
            $document->fontAssetStore()->fontFor($font->reference()->embeddedFont())->postScriptName,
            $fallbackFonts
        );
    }

    public function testFallbackFontsOfAnotherDocumentAreRejected(): void
    {
        $foreign = (new Document())->registerFont(self::NOTO_MONO);
        $document = new Document();
        $own = $document->registerFont(self::NOTO_MONO);
        $options = TextOptions::withFont($own)->andFallbackFonts([$foreign]);

        foreach (
            [
                'width' => fn () => $document->measureTextWidth('A', 12.0, $options),
                'positions' => fn () => $document->measureTextPositions('A', 12.0, $options),
                'drawing' => fn () => $document->addPage()->drawText('A', 50, 780, 12.0, $options),
            ] as $call
        ) {
            try {
                $call();
                self::fail('A fallback font of another document must be rejected.');
            } catch (ValidationException $exception) {
                self::assertSame('The provided font was registered on a different document.', $exception->getMessage());
            }
        }
    }

    public function testAFallbackFontOfTheTextSurvivesTheWayIntoAnotherDocument(): void
    {
        $source = new Document();
        $primary = $source->registerFont(TrueTypeFixture::write('primary', [0x41 => 1], [500, 600]));
        $extended = $source->registerFont(TrueTypeFixture::write('extended', self::EXTENDED, self::EXTENDED_WIDTHS));
        $source->addPage()->drawText('Aé', 50, 780, 10.0, TextOptions::withFont($primary)->andFallbackFonts([$extended]));

        $target = new Document();
        $target->appendDocument($source);
        $output = $target->output();

        self::assertStringContainsString("<0001> Tj\n/F2 10 Tf\n<0001> Tj\n", $output);
        self::assertSame(2, substr_count($output, '/Subtype /Type0'));
    }

    /**
     * @param array<mixed, mixed> $ranges
     */
    #[DataProvider('rangesThatAreNoListOfPairsOfCodePoints')]
    public function testCharacterRangesMustBeAListOfPairsOfCodePoints(array $ranges): void
    {
        $document = new Document();

        $this->expectException(ValidationException::class);

        $document->registerFont(self::NOTO_MONO, $ranges);
    }

    /**
     * @return array<string, array{0: array<mixed, mixed>}>
     */
    public static function rangesThatAreNoListOfPairsOfCodePoints(): array
    {
        return [
            'empty' => [[]],
            'by name' => [['basic' => [0x0000, 0x007F]]],
            'a single code point' => [[0x41]],
            'a range that is no pair' => [[[0x41]]],
            'a range with three' => [[[0x41, 0x5A, 0x61]]],
            'a range by name' => [[['from' => 0x41, 'to' => 0x5A]]],
            'from behind to' => [[[0x5A, 0x41]]],
            'beyond U+10FFFF' => [[[0x41, 0x110000]]],
            'negative' => [[[-1, 0x41]]],
            'a string' => [[['41', '5A']]],
        ];
    }

    /**
     * @param list<int> $codePoints
     */
    private static function assertSegment(EncodedText $segment, string $fontKey, string $bytes, array $codePoints): void
    {
        self::assertSame($fontKey, $segment->font()->key());
        self::assertSame($bytes, $segment->bytes());
        self::assertSame($codePoints, $segment->codePoints());
        self::assertTrue($segment->isHexEncoded());
    }
}
