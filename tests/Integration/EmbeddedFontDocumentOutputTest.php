<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\PageSize;
use Kalle\Pdf\Tests\Support\TrueTypeFixture;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

final class EmbeddedFontDocumentOutputTest extends TestCase
{
    protected function tearDown(): void
    {
        TrueTypeFixture::removeWrittenFiles();
    }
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

    public function testTheFontDescriptorCarriesTheLineMetricsThatCountForTheFont(): void
    {
        // The typographic values of the font differ from those of its `hhea` table, and the font does not ask
        // for them.
        $vertical = [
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
        ];
        $document = new Document();
        $font = $document->registerFont(TrueTypeFixture::write('descriptor', [0x41 => 1], [500, 600], 1000, [4], $vertical));
        $document->addPage()->drawText('A', 50, 780, 12.0, TextOptions::withFont($font));

        self::assertStringContainsString('/Ascent 900 /Descent -200 /CapHeight 700', $document->output());
    }

    private function ttfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';
    }
}
