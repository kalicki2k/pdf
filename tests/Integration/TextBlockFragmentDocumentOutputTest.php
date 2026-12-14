<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\Padding;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\TextBlockOptions;
use PHPUnit\Framework\TestCase;

final class TextBlockFragmentDocumentOutputTest extends TestCase
{
    public function testOutputSupportsManualTextBlockContinuationAcrossPages(): void
    {
        $document = (new Document())
            ->setTitle('Text fragment demo')
            ->setAuthor('kalle/pdf tests');

        $firstPage = $document->addPage();
        $firstResult = $firstPage->drawTextBlockFragment(
            'Alpha Beta Gamma Delta',
            50,
            780,
            45,
            48.8,
            new TextBlockOptions(
                color: Color::rgb(0, 0, 255),
                padding: Padding::uniform(10.0),
                boxStyle: RectangleStyle::fill(Color::rgb(255, 255, 0))
            )
        );

        $continuation = $firstResult->continuation();
        self::assertNotNull($continuation);
        $secondPage = $document->addPage();
        $secondResult = $secondPage->continueTextBlockFragment($continuation, 50, 780, 48.8);

        $output = $document->output();

        self::assertTrue($secondResult->isComplete());
        self::assertSame($output, $document->output());
        self::assertStringStartsWith('%PDF-', $output);
        self::assertStringContainsString('/Title (Text fragment demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString('/Count 2', $output);
        self::assertStringContainsString('/Kids [ 4 0 R 6 0 R ]', $output);
        self::assertStringContainsString("q\n1 1 0 rg\n40 753.2 65 48.8 re\nf\nQ", $output);
        self::assertSame(2, substr_count($output, "q\n1 1 0 rg"));
        self::assertSame(4, substr_count($output, "q\n0 0 1 rg"));
        self::assertStringContainsString('(Alpha) Tj', $output);
        self::assertStringContainsString('(Beta) Tj', $output);
        self::assertStringContainsString('(Gamma) Tj', $output);
        self::assertStringContainsString('(Delta) Tj', $output);
        self::assertStringEndsWith('%%EOF', $output);
    }
}
