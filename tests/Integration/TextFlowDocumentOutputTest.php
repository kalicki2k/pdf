<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\Padding;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\TextAlignment;
use Kalle\Pdf\TextBlockOptions;
use Kalle\Pdf\TextFlowPlan;
use PHPUnit\Framework\TestCase;

final class TextFlowDocumentOutputTest extends TestCase
{
    public function testOutputSupportsAutomaticTextBlockFlowAcrossPages(): void
    {
        $document = (new Document())
            ->setTitle('Text flow demo')
            ->setAuthor('kalle/pdf tests');

        $startPage = $document->addPage();
        $result = $document->flowTextBlock(
            'Alpha Beta Gamma Alpha Beta Gamma',
            $startPage,
            TextFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 45, 48.8),
                continuation: FlowRegion::of(50, 780, 45, 48.8)
            ),
            new TextBlockOptions(
                alignment: TextAlignment::Center,
                color: Color::rgb(0, 0, 255),
                padding: Padding::uniform(10.0),
                boxStyle: RectangleStyle::fill(Color::rgb(255, 255, 0))
            )
        );

        $output = $document->output();

        self::assertTrue($result->isComplete());
        self::assertSame(3, $result->pagesUsed());
        self::assertSame(2, $result->pagesCreated());
        self::assertSame(6, $result->lineCount());
        self::assertSame($output, $document->output());
        self::assertStringStartsWith('%PDF-', $output);
        self::assertStringContainsString('/Title (Text flow demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString('/Count 3', $output);
        self::assertStringContainsString('/Kids [ 4 0 R 6 0 R 8 0 R ]', $output);
        self::assertSame(3, substr_count($output, "q\n1 1 0 rg\n40 753.2 65 48.8 re\nf\nQ"));
        self::assertSame(6, substr_count($output, "q\n0 0 1 rg"));
        self::assertStringContainsString('(Alpha) Tj', $output);
        self::assertStringContainsString('(Gamma) Tj', $output);
        self::assertStringEndsWith('%%EOF', $output);
    }
}
