<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\Padding;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\TextAlignment;
use Kalle\Pdf\TextBlockOptions;
use Kalle\Pdf\TextFlowPlan;
use PHPUnit\Framework\TestCase;

final class TextFlowTest extends TestCase
{
    public function testFlowRegionRejectsInvalidHeightClearly(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Flow region height must be a positive finite number in PDF points.');

        FlowRegion::of(50, 780, 200, 0.0);
    }

    public function testFlowTextBlockReturnsSinglePageResultWhenEverythingFits(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $result = $document->flowTextBlock(
            'Hello flow',
            $startPage,
            TextFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 200, 60),
                continuation: FlowRegion::of(50, 780, 200, 60)
            )
        );
        $output = $document->output();

        self::assertTrue($result->isComplete());
        self::assertSame(1, $result->pagesUsed());
        self::assertSame(0, $result->pagesCreated());
        self::assertSame(1, $result->lineCount());
        self::assertSame($startPage, $result->lastPage());
        self::assertEqualsWithDelta(780.0, $result->finalBaselineY(), 0.0001);
        self::assertStringContainsString("50 780 Td\n(Hello flow) Tj", $output);
    }

    public function testFlowTextBlockContinuesOntoOneAdditionalPage(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $result = $document->flowTextBlock(
            'Alpha Beta Gamma Delta',
            $startPage,
            TextFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 45, 28.8),
                continuation: FlowRegion::of(50, 780, 45, 28.8)
            )
        );
        $output = $document->output();

        self::assertSame(2, $result->pagesUsed());
        self::assertSame(1, $result->pagesCreated());
        self::assertSame(4, $result->lineCount());
        self::assertSame(2, $document->pageCount());
        self::assertStringContainsString('/Count 2', $output);
        self::assertSame(1, substr_count($output, '(Alpha) Tj'));
        self::assertSame(1, substr_count($output, '(Delta) Tj'));
    }

    public function testFlowTextBlockContinuesOntoMultipleAdditionalPages(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $result = $document->flowTextBlock(
            'Alpha Beta Gamma Alpha Beta Gamma',
            $startPage,
            TextFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 45, 28.8),
                continuation: FlowRegion::of(50, 780, 45, 28.8)
            )
        );
        $output = $document->output();

        self::assertSame(3, $result->pagesUsed());
        self::assertSame(2, $result->pagesCreated());
        self::assertSame(6, $result->lineCount());
        self::assertSame(3, $document->pageCount());
        self::assertStringContainsString('/Count 3', $output);
        self::assertStringContainsString('/Kids [ 3 0 R 5 0 R 7 0 R ]', $output);
    }

    public function testFlowTextBlockUsesDistinctFirstAndContinuationRegions(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $document->flowTextBlock(
            'Alpha Beta Gamma Delta',
            $startPage,
            TextFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 45, 28.8),
                continuation: FlowRegion::of(40, 720, 45, 28.8)
            )
        );

        $output = $document->output();

        self::assertStringContainsString("50 780 Td\n(Alpha) Tj", $output);
        self::assertStringContainsString("40 720 Td\n(Gamma) Tj", $output);
        self::assertStringContainsString("40 705.6 Td\n(Delta) Tj", $output);
    }

    public function testFlowTextBlockPreservesStylingAcrossPages(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $result = $document->flowTextBlock(
            'Alpha Beta Gamma Delta',
            $startPage,
            TextFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 45, 48.8),
                continuation: FlowRegion::of(50, 780, 45, 48.8)
            ),
            new TextBlockOptions(
                alignment: TextAlignment::Right,
                color: Color::rgb(0, 0, 255),
                padding: Padding::uniform(10.0),
                boxStyle: RectangleStyle::strokeAndFill(
                    Color::rgb(255, 255, 0),
                    Color::rgb(255, 0, 0)
                )
            )
        );
        $output = $document->output();

        self::assertSame(2, $result->pagesUsed());
        self::assertSame(2, substr_count($output, "q\n1 w\n1 0 0 RG\n1 1 0 rg\n40 753.2 65 48.8 re\nB\nQ"));
        self::assertSame(4, substr_count($output, "q\n0 0 1 rg"));
        self::assertStringContainsString("64.32 780 Td\n(Alpha) Tj", $output);
        self::assertStringContainsString("52.33 780 Td\n(Gamma) Tj", $output);
    }

    public function testFlowTextBlockSupportsEmbeddedFontsAcrossAutoCreatedPages(): void
    {
        $document = new Document();
        $font = $document->registerFont($this->ttfFixturePath());
        $startPage = $document->addPage();

        $result = $document->flowTextBlock(
            'Mono text block Mono text block',
            $startPage,
            TextFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 65, 32.0),
                continuation: FlowRegion::of(50, 780, 65, 32.0)
            ),
            new TextBlockOptions(font: $font, fontSize: 12.0, lineHeight: 16.0)
        );
        $output = $document->output();

        self::assertSame(2, $result->pagesUsed());
        self::assertSame(1, $result->pagesCreated());
        self::assertStringContainsString('/Subtype /Type0', $output);
        self::assertSame(4, preg_match_all('/<[0-9A-F]+> Tj/', $output, $matches));
    }

    public function testFlowTextBlockIsDeterministicForIdenticalInput(): void
    {
        $firstDocument = new Document();
        $firstPage = $firstDocument->addPage();
        $plan = TextFlowPlan::withRegions(
            first: FlowRegion::of(50, 780, 45, 28.8),
            continuation: FlowRegion::of(50, 780, 45, 28.8)
        );

        $secondDocument = new Document();
        $secondPage = $secondDocument->addPage();

        $firstDocument->flowTextBlock('Alpha Beta Gamma Delta', $firstPage, $plan);
        $secondDocument->flowTextBlock(
            'Alpha Beta Gamma Delta',
            $secondPage,
            TextFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 45, 28.8),
                continuation: FlowRegion::of(50, 780, 45, 28.8)
            )
        );

        self::assertSame($firstDocument->output(), $secondDocument->output());
    }

    public function testFlowTextBlockRejectsContinuationRegionsThatCannotFitASingleLine(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(
            'The continuation flow region cannot fit even a single line with the current text block options.'
        );

        try {
            $document->flowTextBlock(
                'Alpha Beta',
                $startPage,
                TextFlowPlan::withRegions(
                    first: FlowRegion::of(50, 780, 45, 14.4),
                    continuation: FlowRegion::of(50, 780, 45, 10.0)
                )
            );
        } finally {
            self::assertSame(1, $document->pageCount());
        }
    }

    public function testFlowTextBlockRejectsStartPagesFromDifferentDocuments(): void
    {
        $foreignDocument = new Document();
        $foreignPage = $foreignDocument->addPage();
        $document = new Document();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided start page does not belong to this document.');

        $document->flowTextBlock(
            'Cross document',
            $foreignPage,
            TextFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 200, 60),
                continuation: FlowRegion::of(50, 780, 200, 60)
            )
        );
    }

    private function ttfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';
    }
}
