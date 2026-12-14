<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\Padding;
use Kalle\Pdf\PageSize;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\Table;
use Kalle\Pdf\TableCell;
use Kalle\Pdf\TableColumn;
use Kalle\Pdf\TableFlowPlan;
use Kalle\Pdf\TableOptions;
use Kalle\Pdf\TableRow;
use Kalle\Pdf\TextBlockOptions;
use PHPUnit\Framework\TestCase;

final class TableFlowTest extends TestCase
{
    public function testFlowTableReturnsSinglePageResultWhenEverythingFits(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $result = $document->flowTable(
            $this->tableWithHeaderRows('Row 1'),
            $startPage,
            TableFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 100, 80.0),
                continuation: FlowRegion::of(50, 760, 100, 80.0)
            )
        );
        $output = $document->output();

        self::assertTrue($result->isComplete());
        self::assertSame(1, $result->pagesUsed());
        self::assertSame(0, $result->pagesCreated());
        self::assertSame(1, $result->rowCount());
        self::assertTrue($result->headerRendered());
        self::assertSame($startPage, $result->lastPage());
        self::assertEqualsWithDelta(707.2, $result->finalY(), 0.0001);
        self::assertSame(1, substr_count($output, '(Item) Tj'));
        self::assertSame(1, substr_count($output, '(Row 1) Tj'));
    }

    public function testFlowTableContinuesOntoOneAdditionalPage(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $result = $document->flowTable(
            $this->tableWithHeaderRows('Row 1', 'Row 2'),
            $startPage,
            TableFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 100, 52.8),
                continuation: FlowRegion::of(50, 760, 100, 52.8)
            )
        );
        $output = $document->output();

        self::assertTrue($result->isComplete());
        self::assertSame(2, $result->pagesUsed());
        self::assertSame(1, $result->pagesCreated());
        self::assertSame(2, $result->rowCount());
        self::assertSame(2, $document->pageCount());
        self::assertStringContainsString('/Count 2', $output);
        self::assertSame(2, substr_count($output, '(Item) Tj'));
        self::assertSame(1, substr_count($output, '(Row 1) Tj'));
        self::assertSame(1, substr_count($output, '(Row 2) Tj'));
    }

    public function testFlowTableContinuesOntoMultipleAdditionalPages(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $result = $document->flowTable(
            $this->tableWithHeaderRows('Row 1', 'Row 2', 'Row 3'),
            $startPage,
            TableFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 100, 52.8),
                continuation: FlowRegion::of(50, 760, 100, 52.8)
            )
        );
        $output = $document->output();

        self::assertTrue($result->isComplete());
        self::assertSame(3, $result->pagesUsed());
        self::assertSame(2, $result->pagesCreated());
        self::assertSame(3, $result->rowCount());
        self::assertSame(3, $document->pageCount());
        self::assertStringContainsString('/Count 3', $output);
        self::assertStringContainsString('/Kids [ 3 0 R 5 0 R 7 0 R ]', $output);
    }

    public function testFlowTablePreservesRepeatedHeaderBehaviorAcrossPages(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $result = $document->flowTable(
            $this->tableWithHeaderRows('Row 1', 'Row 2'),
            $startPage,
            TableFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 100, 52.8),
                continuation: FlowRegion::of(50, 760, 100, 52.8)
            )
        );
        $output = $document->output();

        self::assertTrue($result->headerRendered());
        self::assertSame(2, substr_count($output, '(Item) Tj'));
        self::assertSame(1, substr_count($output, '(Row 1) Tj'));
        self::assertSame(1, substr_count($output, '(Row 2) Tj'));
    }

    public function testFlowTableUsesDistinctFirstAndContinuationRegions(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $document->flowTable(
            $this->tableWithHeaderRows('Row 1', 'Row 2'),
            $startPage,
            TableFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 100, 52.8),
                continuation: FlowRegion::of(40, 700, 100, 52.8)
            )
        );

        $output = $document->output();

        self::assertStringContainsString("50 733.6 100 26.4 re\nB", $output);
        self::assertStringContainsString("50 707.2 100 26.4 re\nS", $output);
        self::assertStringContainsString("40 673.6 100 26.4 re\nB", $output);
        self::assertStringContainsString("40 647.2 100 26.4 re\nS", $output);
    }

    public function testFlowTablePreservesTextColorBackgroundsBordersAndPaddingAcrossPages(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $result = $document->flowTable(
            $this->tableWithoutHeaderRows('Blue 1', 'Blue 2'),
            $startPage,
            TableFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 100, 26.4),
                continuation: FlowRegion::of(50, 760, 100, 26.4)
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
        );
        $output = $document->output();

        self::assertSame(2, $result->pagesUsed());
        self::assertSame(2, substr_count($output, "q\n1 w\n1 0 0 RG\n1 1 0 rg"));
        self::assertSame(2, substr_count($output, "q\n0 0 1 rg\nBT\n/F1 12 Tf"));
        self::assertSame(1, substr_count($output, '(Blue 1) Tj'));
        self::assertSame(1, substr_count($output, '(Blue 2) Tj'));
    }

    public function testFlowTableSupportsEmbeddedFontsAcrossAutoCreatedPages(): void
    {
        $document = new Document();
        $font = $document->registerFont($this->ttfFixturePath());
        $startPage = $document->addPage();

        $result = $document->flowTable(
            $this->tableWithoutHeaderRows('Mono row one', 'Mono row two'),
            $startPage,
            TableFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 120, 26.4),
                continuation: FlowRegion::of(50, 760, 120, 26.4)
            ),
            TableOptions::default()->withBodyCellOptions(
                new TextBlockOptions(
                    font: $font,
                    padding: Padding::uniform(6.0),
                    boxStyle: RectangleStyle::stroke()
                )
            )
        );
        $output = $document->output();

        self::assertSame(2, $result->pagesUsed());
        self::assertSame(1, $result->pagesCreated());
        self::assertStringContainsString('/Subtype /Type0', $output);
        self::assertSame(2, preg_match_all('/<[0-9A-F]+> Tj/', $output));
    }

    public function testFlowTablePreservesMixedFixedAndFlexColumnWidthsAcrossPages(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $result = $document->flowTable(
            Table::withColumns(
                TableColumn::fixed(80),
                TableColumn::flex(1)
            )->withRows(
                TableRow::of(TableCell::text('Row 1A'), TableCell::text('Row 1B')),
                TableRow::of(TableCell::text('Row 2A'), TableCell::text('Row 2B'))
            ),
            $startPage,
            TableFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 180, 26.4),
                continuation: FlowRegion::of(50, 760, 180, 26.4)
            )
        );
        $output = $document->output();

        self::assertSame(2, $result->pagesUsed());
        self::assertSame(2, substr_count($output, "50 733.6 80 26.4 re\nS"));
        self::assertSame(2, substr_count($output, "130 733.6 100 26.4 re\nS"));
    }

    public function testFlowTableUsesTheStartPageSizeForAutoCreatedPages(): void
    {
        $document = new Document();
        $startPage = $document->addPage(new PageSize(300.0, 500.0));

        $result = $document->flowTable(
            $this->tableWithoutHeaderRows('Row 1', 'Row 2'),
            $startPage,
            TableFlowPlan::withRegions(
                first: FlowRegion::of(40, 460, 120, 26.4),
                continuation: FlowRegion::of(40, 460, 120, 26.4)
            )
        );

        self::assertSame(2, $result->pagesUsed());
        self::assertSame(2, $document->pageCount());
        self::assertSame(300.0, $result->lastPage()->size()->width());
        self::assertSame(500.0, $result->lastPage()->size()->height());
    }

    public function testFlowTableIsDeterministicForIdenticalInput(): void
    {
        $plan = TableFlowPlan::withRegions(
            first: FlowRegion::of(50, 760, 100, 52.8),
            continuation: FlowRegion::of(50, 760, 100, 52.8)
        );

        $firstDocument = new Document();
        $firstPage = $firstDocument->addPage();
        $firstDocument->flowTable($this->tableWithHeaderRows('Row 1', 'Row 2'), $firstPage, $plan);

        $secondDocument = new Document();
        $secondPage = $secondDocument->addPage();
        $secondDocument->flowTable(
            $this->tableWithHeaderRows('Row 1', 'Row 2'),
            $secondPage,
            TableFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 100, 52.8),
                continuation: FlowRegion::of(50, 760, 100, 52.8)
            )
        );

        self::assertSame($firstDocument->output(), $secondDocument->output());
    }

    public function testFlowTableRejectsContinuationRegionsThatCannotFitRepeatedHeaderAndOneBodyRow(): void
    {
        $document = new Document();
        $startPage = $document->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(
            'The continuation table flow region cannot fit the repeated header and at least one body row.'
        );

        try {
            $document->flowTable(
                $this->tableWithHeaderRows('Row 1', 'Row 2'),
                $startPage,
                TableFlowPlan::withRegions(
                    first: FlowRegion::of(50, 760, 100, 52.8),
                    continuation: FlowRegion::of(50, 760, 100, 26.4)
                )
            );
        } finally {
            self::assertSame(1, $document->pageCount());
        }
    }

    public function testFlowTableRejectsStartPagesFromDifferentDocuments(): void
    {
        $foreignDocument = new Document();
        $foreignPage = $foreignDocument->addPage();
        $document = new Document();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided start page does not belong to this document.');

        $document->flowTable(
            $this->tableWithHeaderRows('Foreign'),
            $foreignPage,
            TableFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 100, 52.8),
                continuation: FlowRegion::of(50, 760, 100, 52.8)
            )
        );
    }

    private function tableWithHeaderRows(string ...$rows): Table
    {
        return Table::withColumns(TableColumn::flex(1))
            ->withHeader(TableRow::of(TableCell::text('Item')))
            ->withRows(...array_map(
                static fn (string $text): TableRow => TableRow::of(TableCell::text($text)),
                $rows
            ));
    }

    private function tableWithoutHeaderRows(string ...$rows): Table
    {
        return Table::withColumns(TableColumn::flex(1))
            ->withRows(...array_map(
                static fn (string $text): TableRow => TableRow::of(TableCell::text($text)),
                $rows
            ));
    }

    private function ttfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';
    }
}
