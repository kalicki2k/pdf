<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\Padding;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\TextAlignment;
use Kalle\Pdf\TextBlockOptions;
use PHPUnit\Framework\TestCase;

final class TextBlockBoxDocumentOutputTest extends TestCase
{
    public function testOutputSupportsRepresentativePaddedAndBoxedTextBlocks(): void
    {
        $document = (new Document())
            ->setTitle('Text block box demo')
            ->setAuthor('kalle/pdf tests');
        $page = $document->addPage();
        $page->drawTextBlock(
            'Padded block',
            50,
            780,
            100,
            new TextBlockOptions(
                padding: Padding::uniform(10.0),
                boxStyle: RectangleStyle::fill(Color::rgb(255, 255, 0))
            )
        );
        $page->drawTextBlock(
            'Center',
            50,
            700,
            100,
            new TextBlockOptions(
                alignment: TextAlignment::Center,
                color: Color::rgb(0, 0, 255),
                padding: Padding::of(4.0, 6.0, 8.0, 10.0),
                boxStyle: RectangleStyle::strokeAndFill(
                    Color::rgb(0, 255, 0),
                    Color::rgb(255, 0, 0)
                )
            )
        );

        $output = $document->output();

        self::assertSame($output, $document->output());
        self::assertStringStartsWith('%PDF-', $output);
        self::assertStringContainsString('/Title (Text block box demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString("q\n1 1 0 rg\n40 767.6 120 34.4 re\nf\nQ", $output);
        self::assertStringContainsString("q\n1 w\n1 0 0 RG\n0 1 0 rg\n40 689.6 116 26.4 re\nB\nQ", $output);
        self::assertStringContainsString("50 780 Td\n(Padded block) Tj", $output);
        self::assertStringContainsString("81.99 700 Td\n(Center) Tj", $output);
        self::assertStringContainsString("q\n0 0 1 rg\nBT\n/F1 12 Tf\n81.99 700 Td\n(Center) Tj\nET\nQ", $output);
        self::assertStringEndsWith('%%EOF', $output);
    }
}
