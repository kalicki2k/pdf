<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Color;
use Kalle\Pdf\ContentFlowPlan;
use Kalle\Pdf\ContentSequence;
use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\InvalidImageException;
use Kalle\Pdf\Exception\UnsupportedImageException;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\ImageBlockOptions;
use Kalle\Pdf\ImageContentBlock;
use Kalle\Pdf\Padding;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\SpacerBlock;
use Kalle\Pdf\Table;
use Kalle\Pdf\TableCell;
use Kalle\Pdf\TableColumn;
use Kalle\Pdf\TableContentBlock;
use Kalle\Pdf\TableOptions;
use Kalle\Pdf\TableRow;
use Kalle\Pdf\TextAlignment;
use Kalle\Pdf\TextBlockOptions;
use Kalle\Pdf\TextContentBlock;
use PHPUnit\Framework\TestCase;

final class ContentFlowTest extends TestCase
{
    public function testContentSequenceRequiresAtLeastOneBlock(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Content sequences must contain at least one block.');

        ContentSequence::of();
    }

    public function testFlowContentSupportsASingleTextBlock(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $result = $document->flowContent(
            ContentSequence::of(TextContentBlock::of('Hello flow')),
            $startPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 740, 200, 60),
                continuation: FlowRegion::of(50, 780, 200, 60)
            )
        );
        $output = $document->output();

        self::assertTrue($result->isComplete());
        self::assertSame(1, $result->pagesUsed());
        self::assertSame(0, $result->pagesCreated());
        self::assertSame(1, $result->blocksCompleted());
        self::assertSame($startPage, $result->lastPage());
        self::assertEqualsWithDelta(725.6, $result->finalY(), 0.0001);
        self::assertStringContainsString("50 728 Td\n(Hello flow) Tj", $output);
    }

    public function testFlowContentSupportsASingleImageBlock(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $result = $document->flowContent(
            ContentSequence::of(ImageContentBlock::fromPath($this->jpegFixturePath())),
            $startPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 200, 120),
                continuation: FlowRegion::of(50, 780, 200, 120)
            )
        );
        $output = $document->output();

        self::assertTrue($result->isComplete());
        self::assertSame(1, $result->pagesUsed());
        self::assertSame(0, $result->pagesCreated());
        self::assertSame(1, $result->blocksCompleted());
        self::assertSame($startPage, $result->lastPage());
        self::assertEqualsWithDelta(660.0, $result->finalY(), 0.0001);
        self::assertStringContainsString("q\n200 0 0 100 50 660 cm\n/Im1 Do\nQ", $output);
    }

    public function testFlowContentSupportsTextImageAndTableOnOnePage(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $result = $document->flowContent(
            ContentSequence::of(
                TextContentBlock::of('Intro text'),
                SpacerBlock::height(10.0),
                ImageContentBlock::fromPath(
                    $this->jpegFixturePath(),
                    ImageBlockOptions::fitToRegionWidth()
                        ->withMaxHeight(60.0)
                        ->withAlignment(TextAlignment::Center)
                ),
                SpacerBlock::height(10.0),
                TableContentBlock::of(
                    Table::withColumns(TableColumn::flex(1))
                        ->withRows(TableRow::of(TableCell::text('Cell')))
                )
            ),
            $startPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 200, 180),
                continuation: FlowRegion::of(50, 780, 200, 180)
            )
        );
        $output = $document->output();

        self::assertSame(1, $result->pagesUsed());
        self::assertSame(0, $result->pagesCreated());
        self::assertSame(5, $result->blocksCompleted());
        self::assertStringContainsString('(Intro text) Tj', $output);
        self::assertStringContainsString("q\n120 0 0 60 90 675.6 cm\n/Im1 Do\nQ", $output);
        self::assertStringContainsString('(Cell) Tj', $output);
    }

    public function testFlowContentMovesImageBlockToContinuationPageWhenItDoesNotFitRemainingHeight(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $result = $document->flowContent(
            ContentSequence::of(
                TextContentBlock::of('Intro text'),
                ImageContentBlock::fromPath($this->jpegFixturePath())
            ),
            $startPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 200, 110),
                continuation: FlowRegion::of(50, 780, 200, 120)
            )
        );
        $output = $document->output();

        self::assertSame(2, $result->pagesUsed());
        self::assertSame(1, $result->pagesCreated());
        self::assertSame(2, $result->blocksCompleted());
        self::assertSame(2, $document->pageCount());
        self::assertEqualsWithDelta(680.0, $result->finalY(), 0.0001);
        self::assertStringContainsString('/Count 2', $output);
        self::assertStringContainsString('(Intro text) Tj', $output);
        self::assertStringContainsString("q\n200 0 0 100 50 680 cm\n/Im1 Do\nQ", $output);
    }

    public function testFlowContentSupportsImageBlockMaxHeightAndAlignment(): void
    {
        $cases = [
            [TextAlignment::Left, "q\n120 0 0 60 50 700 cm\n/Im1 Do\nQ"],
            [TextAlignment::Center, "q\n120 0 0 60 90 700 cm\n/Im1 Do\nQ"],
            [TextAlignment::Right, "q\n120 0 0 60 130 700 cm\n/Im1 Do\nQ"],
        ];

        foreach ($cases as [$alignment, $expectedMatrix]) {
            $document = new Document();
            $startPage = $document->addPage();

            $result = $document->flowContent(
                ContentSequence::of(
                    ImageContentBlock::fromPath(
                        $this->jpegFixturePath(),
                        ImageBlockOptions::fitToRegionWidth()
                            ->withMaxHeight(60.0)
                            ->withAlignment($alignment)
                    )
                ),
                $startPage,
                ContentFlowPlan::withRegions(
                    first: FlowRegion::of(50, 760, 200, 80),
                    continuation: FlowRegion::of(50, 780, 200, 80)
                )
            );
            $output = $document->output();

            self::assertSame(1, $result->pagesUsed());
            self::assertStringContainsString($expectedMatrix, $output);
        }
    }

    public function testFlowContentSupportsTextThenTableWithSpacerOnOnePage(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $result = $document->flowContent(
            ContentSequence::of(
                TextContentBlock::of('Intro text'),
                SpacerBlock::height(12.0),
                TableContentBlock::of(
                    Table::withColumns(TableColumn::flex(1))
                        ->withRows(TableRow::of(TableCell::text('Cell')))
                )
            ),
            $startPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 100, 100),
                continuation: FlowRegion::of(50, 780, 100, 100)
            )
        );
        $output = $document->output();

        self::assertSame(1, $result->pagesUsed());
        self::assertSame(0, $result->pagesCreated());
        self::assertSame(3, $result->blocksCompleted());
        self::assertStringContainsString('(Intro text) Tj', $output);
        self::assertStringContainsString('(Cell) Tj', $output);
        self::assertStringContainsString("50 707.2 100 26.4 re\nS", $output);
    }

    public function testFlowContentSupportsMixedColumnTables(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $result = $document->flowContent(
            ContentSequence::of(
                TextContentBlock::of('Intro text'),
                TableContentBlock::of(
                    Table::withColumns(
                        TableColumn::fixed(80),
                        TableColumn::flex(1)
                    )->withRows(
                        TableRow::of(TableCell::text('Left'), TableCell::text('Right column text'))
                    )
                )
            ),
            $startPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 180, 80.0),
                continuation: FlowRegion::of(50, 780, 180, 80.0)
            )
        );
        $output = $document->output();

        self::assertSame(1, $result->pagesUsed());
        self::assertSame(2, $result->blocksCompleted());
        self::assertStringContainsString("50 704.8 80 40.8 re\nS", $output);
        self::assertStringContainsString("130 704.8 100 40.8 re\nS", $output);
        self::assertStringContainsString('(Right column) Tj', $output);
        self::assertStringContainsString('(text) Tj', $output);
    }

    public function testFlowContentSupportsTableThenTextAcrossOneAdditionalPage(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $result = $document->flowContent(
            ContentSequence::of(
                TableContentBlock::of($this->twoRowTableWithHeader()),
                TextContentBlock::of('After table')
            ),
            $startPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 100, 52.8),
                continuation: FlowRegion::of(50, 780, 100, 80.0)
            )
        );
        $output = $document->output();

        self::assertSame(2, $result->pagesUsed());
        self::assertSame(1, $result->pagesCreated());
        self::assertSame(2, $result->blocksCompleted());
        self::assertStringContainsString('/Count 2', $output);
        self::assertSame(2, substr_count($output, '(Header) Tj'));
        self::assertSame(1, substr_count($output, '(Row 1) Tj'));
        self::assertSame(1, substr_count($output, '(Row 2) Tj'));
        self::assertSame(1, substr_count($output, '(After table) Tj'));
    }

    public function testFlowContentCanContinueAcrossMultiplePages(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $result = $document->flowContent(
            ContentSequence::of(
                TextContentBlock::of('Alpha Beta Gamma Alpha Beta Gamma'),
                TableContentBlock::of(
                    Table::withColumns(TableColumn::flex(1))
                        ->withRows(TableRow::of(TableCell::text('Tail')))
                )
            ),
            $startPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 45, 28.8),
                continuation: FlowRegion::of(50, 780, 45, 28.8)
            )
        );
        $output = $document->output();

        self::assertSame(4, $result->pagesUsed());
        self::assertSame(3, $result->pagesCreated());
        self::assertSame(2, $result->blocksCompleted());
        self::assertSame(4, $document->pageCount());
        self::assertStringContainsString('/Count 4', $output);
        self::assertSame(2, substr_count($output, '(Alpha) Tj'));
        self::assertSame(2, substr_count($output, '(Gamma) Tj'));
        self::assertSame(1, substr_count($output, '(Tail) Tj'));
    }

    public function testFlowContentPreservesTextAndTableStylingAcrossPages(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $result = $document->flowContent(
            ContentSequence::of(
                TextContentBlock::of(
                    'Alpha Beta Gamma Delta',
                    new TextBlockOptions(
                        alignment: TextAlignment::Right,
                        color: Color::rgb(0, 0, 255),
                        padding: Padding::uniform(10.0),
                        boxStyle: RectangleStyle::strokeAndFill(
                            Color::rgb(255, 255, 0),
                            Color::rgb(255, 0, 0)
                        )
                    )
                ),
                SpacerBlock::height(12.0),
                TableContentBlock::of(
                    Table::withColumns(TableColumn::flex(1))
                        ->withRows(
                            TableRow::of(TableCell::text('Blue table 1')),
                            TableRow::of(TableCell::text('Blue table 2'))
                        ),
                    TableOptions::default()->withBodyCellOptions(
                        new TextBlockOptions(
                            color: Color::rgb(0, 0, 255),
                            padding: Padding::uniform(6.0),
                            boxStyle: RectangleStyle::strokeAndFill(
                                Color::rgb(255, 255, 0),
                                Color::rgb(255, 0, 0)
                            )
                        )
                    )
                )
            ),
            $startPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 45, 48.8),
                continuation: FlowRegion::of(50, 780, 100, 52.8)
            )
        );
        $output = $document->output();

        self::assertSame(4, $result->pagesUsed());
        self::assertSame(3, $result->pagesCreated());
        self::assertSame(4, substr_count($output, "q\n1 w\n1 0 0 RG\n1 1 0 rg"));
        self::assertGreaterThanOrEqual(4, substr_count($output, "q\n0 0 1 rg"));
        self::assertSame(1, substr_count($output, '(Blue table 1) Tj'));
        self::assertSame(1, substr_count($output, '(Blue table 2) Tj'));
    }

    public function testFlowContentSupportsEmbeddedFontsInTextAndTables(): void
    {
        $document = new Document();
        $font = $document->registerFont($this->ttfFixturePath());
        $startPage = $document->addPage();

        $result = $document->flowContent(
            ContentSequence::of(
                TextContentBlock::of(
                    'Mono intro',
                    new TextBlockOptions(font: $font, fontSize: 12.0, lineHeight: 16.0)
                ),
                TableContentBlock::of(
                    Table::withColumns(TableColumn::flex(1))
                        ->withRows(TableRow::of(TableCell::text('Mono cell'))),
                    TableOptions::default()->withBodyCellOptions(
                        new TextBlockOptions(
                            font: $font,
                            fontSize: 12.0,
                            lineHeight: 16.0,
                            padding: Padding::uniform(6.0),
                            boxStyle: RectangleStyle::stroke()
                        )
                    )
                )
            ),
            $startPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 120, 80.0),
                continuation: FlowRegion::of(50, 780, 120, 80.0)
            )
        );
        $output = $document->output();

        self::assertSame(1, $result->pagesUsed());
        self::assertStringContainsString('/Subtype /Type0', $output);
        self::assertSame(2, preg_match_all('/<[0-9A-F]+> Tj/', $output));
    }

    public function testFlowContentSupportsEmbeddedFontsAlongsideImageBlocks(): void
    {
        $document = new Document();
        $font = $document->registerFont($this->ttfFixturePath());
        $startPage = $document->addPage();

        $result = $document->flowContent(
            ContentSequence::of(
                TextContentBlock::of(
                    'Mono intro',
                    new TextBlockOptions(font: $font, fontSize: 12.0, lineHeight: 16.0)
                ),
                SpacerBlock::height(8.0),
                ImageContentBlock::fromPath(
                    $this->jpegFixturePath(),
                    ImageBlockOptions::fitToRegionWidth()->withMaxHeight(60.0)
                ),
                SpacerBlock::height(8.0),
                TableContentBlock::of(
                    Table::withColumns(TableColumn::flex(1))
                        ->withRows(TableRow::of(TableCell::text('Mono cell'))),
                    TableOptions::default()->withBodyCellOptions(
                        new TextBlockOptions(
                            font: $font,
                            fontSize: 12.0,
                            lineHeight: 16.0,
                            padding: Padding::uniform(6.0),
                            boxStyle: RectangleStyle::stroke()
                        )
                    )
                )
            ),
            $startPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 120, 140.0),
                continuation: FlowRegion::of(50, 780, 120, 140.0)
            )
        );
        $output = $document->output();

        self::assertSame(1, $result->pagesUsed());
        self::assertStringContainsString('/Subtype /Type0', $output);
        self::assertSame(2, preg_match_all('/<[0-9A-F]+> Tj/', $output));
        self::assertStringContainsString('/Im1 Do', $output);
    }

    public function testFlowContentIsDeterministicForIdenticalInput(): void
    {
        $plan = ContentFlowPlan::withRegions(
            first: FlowRegion::of(50, 760, 100, 52.8),
            continuation: FlowRegion::of(50, 780, 100, 80.0)
        );
        $sequence = ContentSequence::of(
            TableContentBlock::of($this->twoRowTableWithHeader()),
            ImageContentBlock::fromPath(
                $this->rgbPngFixturePath(),
                ImageBlockOptions::fitToRegionWidth()->withMaxHeight(40.0)
            ),
            TextContentBlock::of('After table')
        );

        $firstDocument = new Document();
        $firstPage = $firstDocument->addPage();
        $firstDocument->flowContent($sequence, $firstPage, $plan);

        $secondDocument = new Document();
        $secondPage = $secondDocument->addPage();
        $secondDocument->flowContent(
            ContentSequence::of(
                TableContentBlock::of($this->twoRowTableWithHeader()),
                ImageContentBlock::fromPath(
                    $this->rgbPngFixturePath(),
                    ImageBlockOptions::fitToRegionWidth()->withMaxHeight(40.0)
                ),
                TextContentBlock::of('After table')
            ),
            $secondPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 100, 52.8),
                continuation: FlowRegion::of(50, 780, 100, 80.0)
            )
        );

        self::assertSame($firstDocument->output(), $secondDocument->output());
    }

    public function testFlowContentRejectsInvalidImagePathsClearly(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $this->expectException(InvalidImageException::class);
        $this->expectExceptionMessage('Image file not found');

        $document->flowContent(
            ContentSequence::of(ImageContentBlock::fromPath(__DIR__ . '/../Fixtures/images/missing.jpg')),
            $startPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 200, 120),
                continuation: FlowRegion::of(50, 780, 200, 120)
            )
        );
    }

    public function testFlowContentRejectsUnsupportedImageFormatsClearly(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $this->expectException(UnsupportedImageException::class);
        $this->expectExceptionMessage('Only grayscale and RGB PNG images are supported');

        $document->flowContent(
            ContentSequence::of(ImageContentBlock::fromPath($this->palettePngFixturePath())),
            $startPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 200, 120),
                continuation: FlowRegion::of(50, 780, 200, 120)
            )
        );
    }

    public function testFlowContentRejectsUnsupportedNonImageFormatsClearly(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $this->expectException(UnsupportedImageException::class);
        $this->expectExceptionMessage('Only JPEG and a limited PNG subset are supported in this alpha.');

        $document->flowContent(
            ContentSequence::of(ImageContentBlock::fromPath($this->ttfFixturePath())),
            $startPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 200, 120),
                continuation: FlowRegion::of(50, 780, 200, 120)
            )
        );
    }

    public function testFlowContentRejectsStartPagesFromDifferentDocuments(): void
    {
        $foreignDocument = new Document();
        $foreignPage = $foreignDocument->addPage();
        $document = new Document();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided start page does not belong to this document.');

        $document->flowContent(
            ContentSequence::of(TextContentBlock::of('Cross document')),
            $foreignPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 740, 200, 60),
                continuation: FlowRegion::of(50, 780, 200, 60)
            )
        );
    }

    public function testFlowContentRejectsContinuationRegionsThatCannotFitCurrentTableBlock(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The continuation content flow region cannot fit the current table block.');

        try {
            $document->flowContent(
                ContentSequence::of(TableContentBlock::of($this->twoRowTableWithHeader())),
                $startPage,
                ContentFlowPlan::withRegions(
                    first: FlowRegion::of(50, 760, 100, 52.8),
                    continuation: FlowRegion::of(50, 780, 100, 40.0)
                )
            );
        } finally {
            self::assertSame(1, $document->pageCount());
        }
    }

    public function testFlowContentRejectsContinuationRegionsThatCannotFitCurrentImageBlock(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The continuation content flow region cannot fit the current image block.');

        try {
            $document->flowContent(
                ContentSequence::of(ImageContentBlock::fromPath($this->jpegFixturePath())),
                $startPage,
                ContentFlowPlan::withRegions(
                    first: FlowRegion::of(50, 760, 200, 90),
                    continuation: FlowRegion::of(50, 780, 200, 80)
                )
            );
        } finally {
            self::assertSame(1, $document->pageCount());
        }
    }

    private function twoRowTableWithHeader(): Table
    {
        return Table::withColumns(TableColumn::flex(1))
            ->withHeader(TableRow::of(TableCell::text('Header')))
            ->withRows(
                TableRow::of(TableCell::text('Row 1')),
                TableRow::of(TableCell::text('Row 2'))
            );
    }

    private function ttfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';
    }

    private function jpegFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/images/sample.jpg';
    }

    private function rgbPngFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/images/sample_rgb.png';
    }

    private function palettePngFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/images/unsupported_palette.png';
    }
}
