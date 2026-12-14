<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\PageSize;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

final class EmbeddedFontDocumentOutputTest extends TestCase
{
    public function testOutputSupportsEmbeddedTrueTypeFontsAcrossMultiplePages(): void
    {
        $document = (new Document())
            ->setTitle('Embedded font demo')
            ->setAuthor('kalle/pdf tests');
        $font = $document->registerFont($this->ttfFixturePath());

        $firstPage = $document->addPage();
        $firstPage->drawText('Embedded First', 50, 780, 12.0, TextOptions::withFont($font));
        $firstPage->drawLine(50, 770, 180, 770, 1.5);

        $secondPage = $document->addPage(new PageSize(300.0, 500.0));
        $secondPage->drawText('Embedded Second', 40, 460, 16.0, TextOptions::withFont($font));

        $output = $document->output();

        self::assertSame($output, $document->output());
        self::assertStringStartsWith('%PDF-', $output);
        self::assertStringContainsString('/Count 2', $output);
        self::assertStringContainsString('/Subtype /Type0', $output);
        self::assertStringContainsString('/Subtype /CIDFontType2', $output);
        self::assertStringContainsString('/FontDescriptor', $output);
        self::assertStringContainsString('/FontFile2', $output);
        self::assertStringContainsString('/Encoding /Identity-H', $output);
        self::assertStringContainsString('/ToUnicode', $output);
        self::assertStringContainsString('/CMapName /Adobe-Identity-UCS def', $output);
        self::assertStringContainsString('/Title (Embedded font demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertMatchesRegularExpression('/\/BaseFont \/[A-Z]{6}\+NotoMono(?:-Regular)?\b/', $output);
        self::assertMatchesRegularExpression('/<([0-9A-F]{4})+> Tj/', $output);
        self::assertSame(1, substr_count($output, '/FontFile2'));
        self::assertStringEndsWith('%%EOF', $output);
    }

    private function ttfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';
    }
}
