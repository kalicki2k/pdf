<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\UnsupportedTextException;
use Kalle\Pdf\PageSize;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

final class EmbeddedFontRenderingTest extends TestCase
{
    public function testOutputSerializesEmbeddedTrueTypeFontObjects(): void
    {
        $document = new Document();
        $font = $document->registerFont($this->ttfFixturePath());
        $page = $document->addPage();
        $page->drawText('Łódź', 50, 780, 12.0, TextOptions::withFont($font));

        $output = $document->output();

        self::assertStringContainsString('/Subtype /Type0', $output);
        self::assertStringContainsString('/Subtype /CIDFontType2', $output);
        self::assertStringContainsString('/FontDescriptor', $output);
        self::assertStringContainsString('/FontFile2', $output);
        self::assertStringContainsString('/Encoding /Identity-H', $output);
        self::assertStringContainsString('/CIDToGIDMap /Identity', $output);
        self::assertStringContainsString('/ToUnicode', $output);
        self::assertMatchesRegularExpression('/\/BaseFont \/[A-Z]{6}\+NotoMono(?:-Regular)?\b/', $output);
        self::assertMatchesRegularExpression('/\/FontName \/[A-Z]{6}\+NotoMono(?:-Regular)?\b/', $output);
        self::assertMatchesRegularExpression('/<[0-9A-F]+> Tj/', $output);
        self::assertStringContainsString('<0141>', $output);
        self::assertStringContainsString('<017A>', $output);
        self::assertSame(1, preg_match('/\/Length1 (\d+) >>\nstream\n/s', $output, $matches));
        $subsetLength = $matches[1] ?? null;
        self::assertNotNull($subsetLength);
        $fixtureSize = filesize($this->ttfFixturePath());
        self::assertNotFalse($fixtureSize);
        self::assertLessThan($fixtureSize, (int) $subsetLength);
    }

    public function testSameEmbeddedFontIsReusedAcrossMultiplePages(): void
    {
        $document = new Document();
        $font = $document->registerFont($this->ttfFixturePath());
        $document->addPage()->drawText('First page', 50, 780, 12.0, TextOptions::withFont($font));
        $document->addPage(new PageSize(300.0, 500.0))->drawText('Second page', 40, 460, 16.0, TextOptions::withFont($font));

        $output = $document->output();

        self::assertSame($output, $document->output());
        self::assertSame(1, substr_count($output, '/Subtype /Type0'));
        self::assertSame(1, substr_count($output, '/Subtype /CIDFontType2'));
        self::assertSame(1, substr_count($output, '/FontFile2'));
        self::assertSame(1, substr_count($output, '/ToUnicode'));
        self::assertSame(2, preg_match_all('/\/Resources << \/Font << \/F1 (\d+) 0 R >> >>/', $output, $matches));
        self::assertCount(1, array_unique($matches[1]));
    }

    public function testOutputRejectsUnsupportedCharactersForEmbeddedFontScope(): void
    {
        $document = new Document();
        $font = $document->registerFont($this->ttfFixturePath());
        $document->addPage()->drawText('Han 漢', 50, 780, 12.0, TextOptions::withFont($font));

        $this->expectException(UnsupportedTextException::class);
        $this->expectExceptionMessage('U+6F22');

        $document->output();
    }

    private function ttfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';
    }
}
