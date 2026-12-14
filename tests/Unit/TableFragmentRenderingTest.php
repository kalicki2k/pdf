<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\Padding;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\Table;
use Kalle\Pdf\TableCell;
use Kalle\Pdf\TableColumn;
use Kalle\Pdf\TableOptions;
use Kalle\Pdf\TableRow;
use Kalle\Pdf\TextBlockOptions;
use PHPUnit\Framework\TestCase;

final class TableFragmentRenderingTest extends TestCase
{
    public function testDrawTableFragmentRendersWholeTableWhenEverythingFits(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $result = $page->drawTableFragment(
            Table::withColumns(TableColumn::flex(1))
                ->withRows(TableRow::of(TableCell::text('Cell'))),
            50,
            760,
            100,
            40.0
        );
        $output = $document->output();

        self::assertTrue($result->isComplete());
        self::assertFalse($result->hasContinuation());
        self::assertSame(1, $result->rowCount());
        self::assertFalse($result->headerRendered());
        self::assertEqualsWithDelta(26.4, $result->height(), 0.0001);
        self::assertEqualsWithDelta(733.6, $result->finalY(), 0.0001);
        self::assertStringContainsString("50 733.6 100 26.4 re\nS", $output);
        self::assertStringContainsString("56 742 Td\n(Cell) Tj", $output);
    }

    public function testDrawTableFragmentRendersPartialBodyAndReturnsContinuation(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $result = $page->drawTableFragment(
            Table::withColumns(TableColumn::flex(1))
                ->withHeader(TableRow::of(TableCell::text('Header')))
                ->withRows(
                    TableRow::of(TableCell::text('Row 1')),
                    TableRow::of(TableCell::text('Row 2')),
                    TableRow::of(TableCell::text('Row 3'))
                ),
            50,
            760,
            100,
            52.8
        );
        $output = $document->output();

        self::assertFalse($result->isComplete());
        self::assertTrue($result->hasContinuation());
        self::assertSame(1, $result->rowCount());
        self::assertTrue($result->headerRendered());
        self::assertEqualsWithDelta(52.8, $result->height(), 0.0001);
        self::assertEqualsWithDelta(707.2, $result->finalY(), 0.0001);
        self::assertSame(2, $result->continuation()?->remainingRowCount());
        self::assertSame(1, substr_count($output, '(Header) Tj'));
        self::assertSame(1, substr_count($output, '(Row 1) Tj'));
        self::assertSame(0, substr_count($output, '(Row 2) Tj'));
        self::assertSame(0, substr_count($output, '(Row 3) Tj'));
    }

    public function testContinueTableFragmentRepeatsHeaderOnSecondPage(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $firstResult = $firstPage->drawTableFragment(
            Table::withColumns(TableColumn::flex(1))
                ->withHeader(TableRow::of(TableCell::text('Header')))
                ->withRows(
                    TableRow::of(TableCell::text('Row 1')),
                    TableRow::of(TableCell::text('Row 2'))
                ),
            50,
            760,
            100,
            52.8
        );
        $continuation = $firstResult->continuation();
        self::assertNotNull($continuation);

        $secondPage = $document->addPage();
        $secondResult = $secondPage->continueTableFragment($continuation, 50, 760, 52.8);
        $output = $document->output();

        self::assertTrue($secondResult->isComplete());
        self::assertSame(1, $secondResult->rowCount());
        self::assertTrue($secondResult->headerRendered());
        self::assertStringContainsString('/Count 2', $output);
        self::assertSame(2, substr_count($output, '(Header) Tj'));
        self::assertSame(1, substr_count($output, '(Row 1) Tj'));
        self::assertSame(1, substr_count($output, '(Row 2) Tj'));
    }

    public function testTableFragmentsPreserveColoredTextBackgroundsAndBordersAcrossPages(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $firstResult = $firstPage->drawTableFragment(
            Table::withColumns(TableColumn::flex(1))
                ->withRows(
                    TableRow::of(TableCell::text('Blue 1')),
                    TableRow::of(TableCell::text('Blue 2'))
                ),
            50,
            760,
            100,
            26.4,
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
        $continuation = $firstResult->continuation();
        self::assertNotNull($continuation);

        $secondPage = $document->addPage();
        $secondPage->continueTableFragment($continuation, 50, 760, 26.4);
        $output = $document->output();

        self::assertSame(2, substr_count($output, "q\n1 w\n1 0 0 RG\n1 1 0 rg"));
        self::assertSame(2, substr_count($output, "q\n0 0 1 rg\nBT\n/F1 12 Tf"));
        self::assertSame(1, substr_count($output, '(Blue 1) Tj'));
        self::assertSame(1, substr_count($output, '(Blue 2) Tj'));
    }

    public function testTableFragmentsSupportEmbeddedFonts(): void
    {
        $document = new Document();
        $font = $document->registerFont($this->ttfFixturePath());
        $page = $document->addPage();

        $result = $page->drawTableFragment(
            Table::withColumns(TableColumn::flex(1))
                ->withRows(
                    TableRow::of(TableCell::text('Mono row one')),
                    TableRow::of(TableCell::text('Mono row two'))
                ),
            50,
            760,
            120,
            26.4,
            TableOptions::default()->withBodyCellOptions(
                new TextBlockOptions(
                    font: $font,
                    padding: Padding::uniform(6.0),
                    boxStyle: RectangleStyle::stroke()
                )
            )
        );
        $continuation = $result->continuation();
        self::assertNotNull($continuation);

        $document->addPage()->continueTableFragment($continuation, 50, 760, 26.4);
        $output = $document->output();

        self::assertStringContainsString('/Subtype /Type0', $output);
        self::assertSame(2, preg_match_all('/<[0-9A-F]+> Tj/', $output));
    }

    public function testTableFragmentsPreserveMixedFixedAndFlexColumnWidthsAcrossPages(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $result = $page->drawTableFragment(
            Table::withColumns(
                TableColumn::fixed(80),
                TableColumn::flex(1)
            )->withRows(
                TableRow::of(TableCell::text('Row 1A'), TableCell::text('Row 1B')),
                TableRow::of(TableCell::text('Row 2A'), TableCell::text('Row 2B'))
            ),
            50,
            760,
            180,
            26.4
        );
        $continuation = $result->continuation();
        self::assertNotNull($continuation);

        $document->addPage()->continueTableFragment($continuation, 50, 760, 26.4);
        $output = $document->output();

        self::assertSame(2, substr_count($output, "50 733.6 80 26.4 re\nS"));
        self::assertSame(2, substr_count($output, "130 733.6 100 26.4 re\nS"));
    }

    public function testTableFragmentBehaviorIsDeterministicForIdenticalInput(): void
    {
        $firstDocument = new Document();
        $firstPage = $firstDocument->addPage();
        $firstResult = $firstPage->drawTableFragment(
            Table::withColumns(TableColumn::flex(1))
                ->withHeader(TableRow::of(TableCell::text('Header')))
                ->withRows(
                    TableRow::of(TableCell::text('Row 1')),
                    TableRow::of(TableCell::text('Row 2'))
                ),
            50,
            760,
            100,
            52.8
        );
        $firstContinuation = $firstResult->continuation();
        self::assertNotNull($firstContinuation);
        $firstDocument->addPage()->continueTableFragment($firstContinuation, 50, 760, 52.8);

        $secondDocument = new Document();
        $secondPage = $secondDocument->addPage();
        $secondResult = $secondPage->drawTableFragment(
            Table::withColumns(TableColumn::flex(1))
                ->withHeader(TableRow::of(TableCell::text('Header')))
                ->withRows(
                    TableRow::of(TableCell::text('Row 1')),
                    TableRow::of(TableCell::text('Row 2'))
                ),
            50,
            760,
            100,
            52.8
        );
        $secondContinuation = $secondResult->continuation();
        self::assertNotNull($secondContinuation);
        $secondDocument->addPage()->continueTableFragment($secondContinuation, 50, 760, 52.8);

        self::assertSame($firstDocument->output(), $secondDocument->output());
    }

    public function testDrawTableFragmentRejectsSingleTooTallRowClearly(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The next table row is too tall to fit into an empty table fragment region.');

        $page->drawTableFragment(
            Table::withColumns(TableColumn::flex(1))
                ->withRows(TableRow::of(TableCell::text('Alpha Beta Gamma'))),
            50,
            760,
            60,
            40.0
        );
    }

    public function testDrawTableFragmentRejectsInvalidMaxHeightClearly(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Table fragment max height must be a positive finite number in PDF points.');

        $page->drawTableFragment(
            Table::withColumns(TableColumn::flex(1))
                ->withRows(TableRow::of(TableCell::text('Invalid'))),
            50,
            760,
            100,
            0.0
        );
    }

    private function ttfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';
    }
}
