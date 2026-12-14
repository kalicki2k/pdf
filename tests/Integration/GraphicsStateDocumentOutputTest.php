<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\LineStyle;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\TextBlockOptions;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

final class GraphicsStateDocumentOutputTest extends TestCase
{
    public function testOutputSupportsRepresentativeTextAndShapeStyling(): void
    {
        $document = (new Document())
            ->setTitle('Graphics state demo')
            ->setAuthor('kalle/pdf tests');
        $page = $document->addPage();
        $page->drawText('Colored text', 50, 780, 12.0, TextOptions::withColor(Color::rgb(255, 0, 0)));
        $page->drawTextBlock(
            'Blue block',
            50,
            750,
            120,
            new TextBlockOptions(color: Color::rgb(0, 0, 255))
        );
        $page->drawLine(50, 720, 180, 720, 2.0, LineStyle::withColor(Color::rgb(0, 128, 255)));
        $page->drawRect(50, 660, 120, 40, 2.0, RectangleStyle::fill(Color::rgb(255, 255, 0)));
        $page->drawRect(200, 660, 120, 40, 2.0, RectangleStyle::strokeAndFill(
            Color::rgb(0, 255, 0),
            Color::rgb(255, 0, 0)
        ));

        $output = $document->output();

        self::assertSame($output, $document->output());
        self::assertStringStartsWith('%PDF-', $output);
        self::assertStringContainsString('/Title (Graphics state demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString("q\n1 0 0 rg\nBT\n/F1 12 Tf\n50 780 Td\n(Colored text) Tj\nET\nQ", $output);
        self::assertStringContainsString("q\n0 0 1 rg\nBT\n/F1 12 Tf\n50 750 Td\n(Blue block) Tj\nET\nQ", $output);
        self::assertStringContainsString("q\n2 w\n0 0.5 1 RG\n50 720 m\n180 720 l\nS\nQ", $output);
        self::assertStringContainsString("q\n1 1 0 rg\n50 660 120 40 re\nf\nQ", $output);
        self::assertStringContainsString("q\n2 w\n1 0 0 RG\n0 1 0 rg\n200 660 120 40 re\nB\nQ", $output);
        self::assertStringEndsWith('%%EOF', $output);
    }
}
