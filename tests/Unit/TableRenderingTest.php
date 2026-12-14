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

final class TableRenderingTest extends TestCase
{
    public function testDrawTableRendersSimpleOneRowTable(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $result = $page->drawTable(
            Table::withColumns(TableColumn::flex(1), TableColumn::flex(1))
                ->withRows(
                    TableRow::of(TableCell::text('A'), TableCell::text('B'))
                ),
            50,
            760,
            120
        );
        $output = $document->output();

        self::assertSame(1, $result->rowCount());
        self::assertFalse($result->headerRendered());
        self::assertEqualsWithDelta(26.4, $result->height(), 0.0001);
        self::assertEqualsWithDelta(733.6, $result->finalY(), 0.0001);
        self::assertStringContainsString("50 733.6 60 26.4 re\nS", $output);
        self::assertStringContainsString("110 733.6 60 26.4 re\nS", $output);
        self::assertStringContainsString("56 742 Td\n(A) Tj", $output);
        self::assertStringContainsString("116 742 Td\n(B) Tj", $output);
    }

    public function testDrawTableRendersHeaderRowWithDifferentStyleThanBody(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $result = $page->drawTable(
            Table::withColumns(TableColumn::flex(1), TableColumn::flex(1))
                ->withHeader(TableRow::of(TableCell::text('Head A'), TableCell::text('Head B')))
                ->withRows(TableRow::of(TableCell::text('Body A'), TableCell::text('Body B'))),
            50,
            760,
            120
        );
        $output = $document->output();

        self::assertSame(1, $result->rowCount());
        self::assertTrue($result->headerRendered());
        self::assertSame(2, substr_count($output, "q\n1 w\n0.94 0.94 0.94 rg"));
        self::assertSame(2, substr_count($output, "re\nS\nQ"));
        self::assertStringContainsString('(Head A) Tj', $output);
        self::assertStringContainsString('(Body B) Tj', $output);
    }

    public function testWrappedCellTextAffectsRowHeight(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $result = $page->drawTable(
            Table::withColumns(TableColumn::flex(1), TableColumn::flex(1))
                ->withRows(
                    TableRow::of(TableCell::text('Alpha Beta Gamma'), TableCell::text('1'))
                ),
            50,
            760,
            120
        );
        $output = $document->output();

        self::assertEqualsWithDelta(55.2, $result->height(), 0.0001);
        self::assertStringContainsString("50 704.8 60 55.2 re\nS", $output);
        self::assertStringContainsString("110 704.8 60 55.2 re\nS", $output);
        self::assertStringContainsString('(Alpha) Tj', $output);
        self::assertStringContainsString('(Beta) Tj', $output);
        self::assertStringContainsString('(Gamma) Tj', $output);
    }

    public function testColumnWidthsAreResolvedDeterministicallyFromFlexColumns(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $page->drawTable(
            Table::withColumns(
                TableColumn::flex(2),
                TableColumn::flex(1),
                TableColumn::flex(1)
            )->withRows(
                TableRow::of(
                    TableCell::text('Left'),
                    TableCell::text('Mid'),
                    TableCell::text('Right')
                )
            ),
            50,
            760,
            400
        );
        $output = $document->output();

        self::assertStringContainsString("50 733.6 200 26.4 re\nS", $output);
        self::assertStringContainsString("250 733.6 100 26.4 re\nS", $output);
        self::assertStringContainsString("350 733.6 100 26.4 re\nS", $output);
    }

    public function testDrawTableSupportsAllFixedColumns(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $page->drawTable(
            Table::withColumns(
                TableColumn::fixed(80),
                TableColumn::fixed(40)
            )->withRows(
                TableRow::of(
                    TableCell::text('Left'),
                    TableCell::text('Right')
                )
            ),
            50,
            760,
            140
        );
        $output = $document->output();

        self::assertStringContainsString("50 719.2 80 40.8 re\nS", $output);
        self::assertStringContainsString("130 719.2 40 40.8 re\nS", $output);
    }

    public function testDrawTableSupportsMixedFixedAndFlexColumns(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $page->drawTable(
            Table::withColumns(
                TableColumn::fixed(80),
                TableColumn::flex(1),
                TableColumn::flex(2)
            )->withRows(
                TableRow::of(
                    TableCell::text('Fixed'),
                    TableCell::text('Flex A'),
                    TableCell::text('Flex B')
                )
            ),
            50,
            760,
            320
        );
        $output = $document->output();

        self::assertStringContainsString("50 733.6 80 26.4 re\nS", $output);
        self::assertStringContainsString("130 733.6 80 26.4 re\nS", $output);
        self::assertStringContainsString("210 733.6 160 26.4 re\nS", $output);
    }

    public function testDrawTableSupportsWrappedTextWithMixedFixedAndFlexColumns(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $result = $page->drawTable(
            Table::withColumns(
                TableColumn::fixed(70),
                TableColumn::flex(1)
            )->withRows(
                TableRow::of(
                    TableCell::text('Alpha Beta Gamma'),
                    TableCell::text('Body')
                )
            ),
            50,
            760,
            180
        );
        $output = $document->output();

        self::assertGreaterThan(26.4, $result->height());
        self::assertStringContainsString("50 704.8 70 55.2 re\nS", $output);
        self::assertStringContainsString("120 704.8 110 55.2 re\nS", $output);
        self::assertStringContainsString('(Alpha) Tj', $output);
        self::assertStringContainsString('(Beta) Tj', $output);
        self::assertStringContainsString('(Gamma) Tj', $output);
    }

    public function testDrawTableSupportsCellPadding(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $result = $page->drawTable(
            Table::withColumns(TableColumn::flex(1))
                ->withRows(TableRow::of(TableCell::text('Pad'))),
            50,
            760,
            100,
            TableOptions::default()->withBodyCellOptions(
                new TextBlockOptions(
                    padding: Padding::uniform(10.0),
                    boxStyle: RectangleStyle::stroke()
                )
            )
        );
        $output = $document->output();

        self::assertEqualsWithDelta(34.4, $result->height(), 0.0001);
        self::assertStringContainsString("50 725.6 100 34.4 re\nS", $output);
        self::assertStringContainsString("60 738 Td\n(Pad) Tj", $output);
    }

    public function testDrawTableSupportsEmbeddedFontsInCells(): void
    {
        $document = new Document();
        $font = $document->registerFont($this->ttfFixturePath());
        $page = $document->addPage();

        $page->drawTable(
            Table::withColumns(TableColumn::flex(1))
                ->withRows(TableRow::of(TableCell::text('Łódź blok'))),
            50,
            760,
            100,
            TableOptions::default()->withBodyCellOptions(
                new TextBlockOptions(
                    font: $font,
                    padding: Padding::uniform(6.0),
                    boxStyle: RectangleStyle::stroke()
                )
            )
        );
        $output = $document->output();

        self::assertStringContainsString('/Subtype /Type0', $output);
        self::assertMatchesRegularExpression('/<[0-9A-F]+> Tj/', $output);
    }

    public function testDrawTableSupportsColoredTextAndCellBackgrounds(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $page->drawTable(
            Table::withColumns(TableColumn::flex(1))
                ->withRows(TableRow::of(TableCell::text('Blue'))),
            50,
            760,
            100,
            TableOptions::default()->withBodyCellOptions(
                new TextBlockOptions(
                    color: Color::rgb(0, 0, 255),
                    padding: Padding::uniform(6.0),
                    boxStyle: RectangleStyle::fill(Color::rgb(255, 255, 0))
                )
            )
        );
        $output = $document->output();

        self::assertStringContainsString("q\n1 1 0 rg\n50 733.6 100 26.4 re\nf\nQ", $output);
        self::assertStringContainsString("q\n0 0 1 rg\nBT\n/F1 12 Tf\n56 742 Td\n(Blue) Tj\nET\nQ", $output);
    }

    public function testDrawTableIsDeterministicForIdenticalInput(): void
    {
        $firstDocument = new Document();
        $firstPage = $firstDocument->addPage();
        $table = Table::withColumns(TableColumn::flex(1), TableColumn::flex(1))
            ->withHeader(TableRow::of(TableCell::text('A'), TableCell::text('B')))
            ->withRows(TableRow::of(TableCell::text('1'), TableCell::text('2')));
        $firstPage->drawTable($table, 50, 760, 120);

        $secondDocument = new Document();
        $secondPage = $secondDocument->addPage();
        $secondPage->drawTable(
            Table::withColumns(TableColumn::flex(1), TableColumn::flex(1))
                ->withHeader(TableRow::of(TableCell::text('A'), TableCell::text('B')))
                ->withRows(TableRow::of(TableCell::text('1'), TableCell::text('2'))),
            50,
            760,
            120
        );

        self::assertSame($firstDocument->output(), $secondDocument->output());
    }

    public function testDrawTableRejectsInvalidTableWidthClearly(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Table width must be a positive finite number in PDF points.');

        $page->drawTable(
            Table::withColumns(TableColumn::flex(1))->withRows(TableRow::of(TableCell::text('A'))),
            50,
            760,
            0.0
        );
    }

    public function testDrawTableRejectsPaddingThatConsumesEntireColumnWidth(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Table column width must remain positive after applying cell padding.');

        $page->drawTable(
            Table::withColumns(TableColumn::flex(1))->withRows(TableRow::of(TableCell::text('A'))),
            50,
            760,
            20.0,
            TableOptions::default()->withBodyCellOptions(
                new TextBlockOptions(
                    padding: Padding::uniform(11.0),
                    boxStyle: RectangleStyle::stroke()
                )
            )
        );
    }

    public function testDrawTableRejectsFixedColumnOverflowClearly(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Fixed table column widths exceed the available table width.');

        $page->drawTable(
            Table::withColumns(
                TableColumn::fixed(90),
                TableColumn::fixed(50)
            )->withRows(
                TableRow::of(TableCell::text('A'), TableCell::text('B'))
            ),
            50,
            760,
            100
        );
    }

    public function testDrawTableRejectsMissingRemainingWidthForFlexColumnsClearly(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Table flex columns require remaining table width after fixed columns are allocated.');

        $page->drawTable(
            Table::withColumns(
                TableColumn::fixed(100),
                TableColumn::flex(1)
            )->withRows(
                TableRow::of(TableCell::text('A'), TableCell::text('B'))
            ),
            50,
            760,
            100
        );
    }

    private function ttfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';
    }
}
