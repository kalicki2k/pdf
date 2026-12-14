<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Color;
use Kalle\Pdf\ContentFlowPlan;
use Kalle\Pdf\ContentSequence;
use Kalle\Pdf\Document;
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

final class ContentFlowDocumentOutputTest extends TestCase
{
    public function testOutputSupportsMixedContentFlowAcrossPages(): void
    {
        $document = (new Document())
            ->setTitle('Content flow demo')
            ->setAuthor('kalle/pdf tests');

        $startPage = $document->addPage();
        $result = $document->flowContent(
            ContentSequence::of(
                TextContentBlock::of(
                    'Introduction paragraph for the mixed-content flow helper.',
                    new TextBlockOptions(
                        alignment: TextAlignment::Left,
                        color: Color::rgb(0, 0, 255),
                        padding: Padding::uniform(10.0),
                        boxStyle: RectangleStyle::fill(Color::rgb(255, 255, 0))
                    )
                ),
                SpacerBlock::height(12.0),
                TableContentBlock::of(
                    Table::withColumns(
                        TableColumn::flex(2),
                        TableColumn::flex(1),
                        TableColumn::flex(1)
                    )
                        ->withHeader(
                            TableRow::of(
                                TableCell::text('Product'),
                                TableCell::text('Qty'),
                                TableCell::text('Price')
                            )
                        )
                        ->withRows(
                            TableRow::of(
                                TableCell::text('Notebook'),
                                TableCell::text('2'),
                                TableCell::text('$12.00')
                            ),
                            TableRow::of(
                                TableCell::text('Longer item name that should wrap across a narrow cell'),
                                TableCell::text('1'),
                                TableCell::text('$99.00')
                            )
                        ),
                    TableOptions::default()
                        ->withHeaderCellOptions(
                            new TextBlockOptions(
                                alignment: TextAlignment::Center,
                                padding: Padding::uniform(6.0),
                                color: Color::rgb(255, 255, 255),
                                boxStyle: RectangleStyle::fill(Color::rgb(40, 40, 40))
                            )
                        )
                        ->withBodyCellOptions(
                            new TextBlockOptions(
                                padding: Padding::uniform(6.0),
                                color: Color::rgb(0, 0, 255),
                                boxStyle: RectangleStyle::strokeAndFill(
                                    Color::rgb(255, 255, 0),
                                    Color::rgb(255, 0, 0)
                                )
                            )
                        )
                ),
                SpacerBlock::height(12.0),
                TextContentBlock::of('Closing notes after the table.')
            ),
            $startPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 400, 110.0),
                continuation: FlowRegion::of(50, 780, 400, 110.0)
            )
        );

        $output = $document->output();

        self::assertTrue($result->isComplete());
        self::assertSame(2, $result->pagesUsed());
        self::assertSame(1, $result->pagesCreated());
        self::assertSame(5, $result->blocksCompleted());
        self::assertSame($output, $document->output());
        self::assertStringStartsWith('%PDF-', $output);
        self::assertStringContainsString('/Title (Content flow demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString('/Count 2', $output);
        self::assertStringContainsString('(Introduction paragraph for the mixed-content flow helper.) Tj', $output);
        self::assertSame(2, substr_count($output, '(Product) Tj'));
        self::assertStringContainsString('(Notebook) Tj', $output);
        self::assertStringContainsString('(Longer item name that should) Tj', $output);
        self::assertStringContainsString('(wrap across a narrow cell) Tj', $output);
        self::assertStringContainsString('(Closing notes after the table.) Tj', $output);
        self::assertGreaterThanOrEqual(1, substr_count($output, "q\n1 1 0 rg"));
        self::assertGreaterThanOrEqual(2, substr_count($output, "q\n0 0 1 rg"));
        self::assertStringEndsWith('%%EOF', $output);
    }

    public function testOutputSupportsMixedContentFlowWithImageBlocksAcrossPages(): void
    {
        $document = (new Document())
            ->setTitle('Content flow with image demo')
            ->setAuthor('kalle/pdf tests');

        $startPage = $document->addPage();
        $result = $document->flowContent(
            ContentSequence::of(
                TextContentBlock::of(
                    'Quarterly report summary.',
                    new TextBlockOptions(
                        color: Color::rgb(0, 0, 255)
                    )
                ),
                SpacerBlock::height(10.0),
                ImageContentBlock::fromPath(
                    __DIR__ . '/../Fixtures/images/sample_rgb.png',
                    ImageBlockOptions::fitToRegionWidth()
                        ->withMaxHeight(70.0)
                        ->withAlignment(TextAlignment::Center)
                ),
                SpacerBlock::height(10.0),
                TableContentBlock::of(
                    Table::withColumns(
                        TableColumn::flex(2),
                        TableColumn::flex(1)
                    )
                        ->withHeader(
                            TableRow::of(
                                TableCell::text('Item'),
                                TableCell::text('Value')
                            )
                        )
                        ->withRows(
                            TableRow::of(
                                TableCell::text('Revenue'),
                                TableCell::text('$120k')
                            ),
                            TableRow::of(
                                TableCell::text('Costs'),
                                TableCell::text('$45k')
                            )
                        ),
                    TableOptions::default()
                        ->withHeaderCellOptions(
                            new TextBlockOptions(
                                alignment: TextAlignment::Center,
                                padding: Padding::uniform(6.0),
                                color: Color::rgb(255, 255, 255),
                                boxStyle: RectangleStyle::fill(Color::rgb(40, 40, 40))
                            )
                        )
                        ->withBodyCellOptions(
                            new TextBlockOptions(
                                padding: Padding::uniform(6.0),
                                color: Color::rgb(0, 0, 255),
                                boxStyle: RectangleStyle::strokeAndFill(
                                    Color::rgb(255, 255, 0),
                                    Color::rgb(255, 0, 0)
                                )
                            )
                        )
                ),
                SpacerBlock::height(12.0),
                TextContentBlock::of('Closing note after the chart and table.')
            ),
            $startPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 200, 110.0),
                continuation: FlowRegion::of(50, 780, 200, 140.0)
            )
        );

        $output = $document->output();

        self::assertTrue($result->isComplete());
        self::assertSame(2, $result->pagesUsed());
        self::assertSame(1, $result->pagesCreated());
        self::assertSame(7, $result->blocksCompleted());
        self::assertSame($output, $document->output());
        self::assertStringContainsString('/Title (Content flow with image demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString('/Count 2', $output);
        self::assertStringContainsString('(Quarterly report summary.) Tj', $output);
        self::assertStringContainsString("q\n140 0 0 70 80 685.6 cm\n/Im1 Do\nQ", $output);
        self::assertStringContainsString('/Subtype /Image', $output);
        self::assertStringContainsString('/Filter /FlateDecode', $output);
        self::assertSame(1, substr_count($output, '(Item) Tj'));
        self::assertStringContainsString('(Revenue) Tj', $output);
        self::assertStringContainsString('(Costs) Tj', $output);
        self::assertStringContainsString('(Closing note after the chart and) Tj', $output);
        self::assertStringContainsString('(table.) Tj', $output);
        self::assertStringEndsWith('%%EOF', $output);
    }
}
