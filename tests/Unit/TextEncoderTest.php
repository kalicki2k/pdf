<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Exception\UnsupportedTextException;
use Kalle\Pdf\Internal\Font\FontAssetStore;
use Kalle\Pdf\Internal\Text\FontReference;
use Kalle\Pdf\Internal\Text\TextEncoder;
use Kalle\Pdf\Internal\Text\TextRun;
use PHPUnit\Framework\TestCase;

final class TextEncoderTest extends TestCase
{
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
        $reference = $store->resolvePath(__DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf');
        $encoder = new TextEncoder($store->snapshot());
        $textRun = new TextRun('Łódź', FontReference::embedded($reference));

        self::assertMatchesRegularExpression('/^[0-9A-F]+$/', $encoder->encode($textRun));
        self::assertSame([321, 243, 100, 378], $encoder->encodeBytes($textRun)->codePoints());
        self::assertTrue($encoder->encodeBytes($textRun)->isHexEncoded());
        self::assertSame(2, $encoder->encodeBytes($textRun)->codeUnitByteLength());
    }

    public function testEncodeBytesSharesTheSameValidatedEncodingPath(): void
    {
        $encoder = new TextEncoder();
        $textRun = new TextRun('Measure me', FontReference::helvetica());

        self::assertSame('Measure me', $encoder->encodeBytes($textRun)->bytes());
    }

    public function testEncodeBytesSupportsUtf8TextForEmbeddedFonts(): void
    {
        $store = new FontAssetStore();
        $reference = $store->resolvePath(__DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf');
        $encoder = new TextEncoder($store->snapshot());
        $encoded = $encoder->encodeBytes(new TextRun('Žluť', FontReference::embedded($reference)));

        self::assertSame([381, 108, 117, 357], $encoded->codePoints());
        self::assertSame(2, $encoded->codeUnitByteLength());
        self::assertTrue($encoded->isHexEncoded());
        self::assertCount(4, $encoded->codeUnits());
    }
}
