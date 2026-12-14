<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\Padding;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\Table;
use Kalle\Pdf\TableCell;
use Kalle\Pdf\TableColumn;
use Kalle\Pdf\TableOptions;
use Kalle\Pdf\TableRow;
use Kalle\Pdf\TextAlignment;
use Kalle\Pdf\TextBlockOptions;
use PHPUnit\Framework\TestCase;

final class TableDocumentOutputTest extends TestCase
{
    public function testOutputSupportsStructuredTableRendering(): void
    {
        $document = (new Document())
            ->setTitle('Table demo')
            ->setAuthor('kalle/pdf tests');
        $page = $document->addPage();

        $result = $page->drawTable(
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
                        TableCell::text('Longer item name that should wrap'),
                        TableCell::text('1'),
                        TableCell::text('$99.00')
                    )
                ),
            50,
            760,
            400,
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
                        alignment: TextAlignment::Left,
                        padding: Padding::uniform(6.0),
                        color: Color::rgb(0, 0, 255),
                        boxStyle: RectangleStyle::stroke()
                    )
                )
        );

        $output = $document->output();

        self::assertSame(2, $result->rowCount());
        self::assertTrue($result->headerRendered());
        self::assertGreaterThan(70.0, $result->height());
        self::assertSame($output, $document->output());
        self::assertStringStartsWith('%PDF-', $output);
        self::assertStringContainsString('/Title (Table demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertSame(3, substr_count($output, '(Product) Tj') + substr_count($output, '(Qty) Tj') + substr_count($output, '(Price) Tj'));
        self::assertStringContainsString('(Notebook) Tj', $output);
        self::assertStringContainsString('(Longer item name that should) Tj', $output);
        self::assertStringContainsString('(wrap) Tj', $output);
        self::assertStringContainsString('($99.00) Tj', $output);
        self::assertStringContainsString("q\n0.16 0.16 0.16 rg", $output);
        self::assertStringContainsString("q\n0 0 1 rg", $output);
        self::assertStringEndsWith('%%EOF', $output);
    }

    public function testOutputSupportsMixedFixedAndFlexColumns(): void
    {
        $document = (new Document())
            ->setTitle('Mixed table demo')
            ->setAuthor('kalle/pdf tests');
        $page = $document->addPage();

        $result = $page->drawTable(
            Table::withColumns(
                TableColumn::fixed(90),
                TableColumn::flex(1),
                TableColumn::flex(2)
            )->withRows(
                TableRow::of(
                    TableCell::text('SKU-001'),
                    TableCell::text('Short'),
                    TableCell::text('Longer description that should wrap in the widest column')
                )
            ),
            50,
            760,
            390
        );

        $output = $document->output();

        self::assertSame(1, $result->rowCount());
        self::assertStringContainsString('/Title (Mixed table demo)', $output);
        self::assertStringContainsString('50 719.2 90 40.8 re', $output);
        self::assertStringContainsString('140 719.2 100 40.8 re', $output);
        self::assertStringContainsString('240 719.2 200 40.8 re', $output);
        self::assertStringContainsString('(Longer description that should) Tj', $output);
        self::assertStringContainsString('(wrap in the widest column) Tj', $output);
    }
}
