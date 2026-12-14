<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\PageSize;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

final class TextRenderingTest extends TestCase
{
    public function testOutputSerializesTextOperatorsAndFontResources(): void
    {
        $document = new Document();
        $page = $document->addPage();
        $page->drawText('Hello World', 50, 780);

        $output = $document->output();

        self::assertStringContainsString("BT\n/F1 12 Tf\n50 780 Td\n(Hello World) Tj\nET", $output);
        self::assertStringContainsString('/Resources << /Font << /F1 5 0 R >> >>', $output);
        self::assertStringContainsString('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding /ToUnicode', $output);
        self::assertStringContainsString('/CMapName /Adobe-Identity-UCS def', $output);
    }

    public function testOutputEscapesPdfLiteralStringCharacters(): void
    {
        $document = new Document();
        $page = $document->addPage();
        $page->drawText('Value \\ (test)', 50, 780);

        $output = $document->output();

        self::assertStringContainsString('(Value \\\\ \\(test\\)) Tj', $output);
    }

    public function testMultipleTextCommandsOnSamePageProduceMultipleTextBlocks(): void
    {
        $document = new Document();
        $page = $document->addPage();
        $page->drawText('First', 50, 780);
        $page->drawText('Second', 50, 760, 18);

        $output = $document->output();

        self::assertSame(2, preg_match_all('/^BT$/m', $output, $matches));
        self::assertStringContainsString('(First) Tj', $output);
        self::assertStringContainsString('/F1 18 Tf', $output);
        self::assertStringContainsString('(Second) Tj', $output);
    }

    public function testOutputSerializesTextColorWhenConfigured(): void
    {
        $document = new Document();
        $page = $document->addPage();
        $page->drawText('Colored', 50, 780, 12.0, TextOptions::withColor(Color::rgb(255, 0, 0)));

        $output = $document->output();

        self::assertStringContainsString("q\n1 0 0 rg\nBT\n/F1 12 Tf\n50 780 Td\n(Colored) Tj\nET\nQ", $output);
    }

    public function testTextCanAppearOnMultiplePagesWithSharedFontObject(): void
    {
        $document = new Document();
        $document->addPage()->drawText('First page', 50, 780);
        $document->addPage(new PageSize(300.0, 500.0))->drawText('Second page', 40, 460, 16);

        $output = $document->output();

        self::assertStringContainsString('/Count 2', $output);
        self::assertStringContainsString('/Kids [ 3 0 R 5 0 R ]', $output);
        self::assertSame(2, substr_count($output, '/Resources << /Font << /F1 7 0 R >> >>'));
        self::assertSame(1, substr_count($output, '/BaseFont /Helvetica'));
        self::assertSame(1, substr_count($output, '/ToUnicode'));
        self::assertStringContainsString('(First page) Tj', $output);
        self::assertStringContainsString('(Second page) Tj', $output);
    }

    public function testDrawTextRejectsInvalidFontSize(): void
    {
        $page = (new Document())->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Font size must be a positive finite number in PDF points.');

        $page->drawText('Invalid', 50, 780, 0.0);
    }

    public function testDrawTextRejectsNonFiniteCoordinates(): void
    {
        $page = (new Document())->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('x coordinate must be a finite number in PDF points.');

        $page->drawText('Invalid', INF, 780);
    }

    public function testDrawTextAllowsNegativeCoordinates(): void
    {
        $document = new Document();
        $document->addPage()->drawText('Off page', -10, -20);

        $output = $document->output();

        self::assertStringContainsString("-10 -20 Td\n(Off page) Tj", $output);
    }
}
