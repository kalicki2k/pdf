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

final class TableFragmentDocumentOutputTest extends TestCase
{
    public function testOutputSupportsManualTableContinuationAcrossPages(): void
    {
        $document = (new Document())
            ->setTitle('Table fragment demo')
            ->setAuthor('kalle/pdf tests');

        $table = Table::withColumns(TableColumn::flex(1))
            ->withHeader(TableRow::of(TableCell::text('Item')))
            ->withRows(
                TableRow::of(TableCell::text('Alpha')),
                TableRow::of(TableCell::text('Beta'))
            );

        $options = TableOptions::default()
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
            );

        $firstPage = $document->addPage();
        $firstResult = $firstPage->drawTableFragment($table, 50, 760, 120, 52.8, $options);
        $continuation = $firstResult->continuation();
        self::assertNotNull($continuation);

        $secondPage = $document->addPage();
        $secondResult = $secondPage->continueTableFragment($continuation, 50, 760, 52.8);

        $output = $document->output();

        self::assertTrue($secondResult->isComplete());
        self::assertSame($output, $document->output());
        self::assertStringStartsWith('%PDF-', $output);
        self::assertStringContainsString('/Title (Table fragment demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString('/Count 2', $output);
        self::assertSame(2, substr_count($output, '(Item) Tj'));
        self::assertSame(1, substr_count($output, '(Alpha) Tj'));
        self::assertSame(1, substr_count($output, '(Beta) Tj'));
        self::assertSame(2, substr_count($output, "q\n0.16 0.16 0.16 rg"));
        self::assertSame(2, substr_count($output, "q\n1 w\n1 0 0 RG\n1 1 0 rg"));
        self::assertSame(2, substr_count($output, "q\n0 0 1 rg"));
        self::assertStringEndsWith('%%EOF', $output);
    }
}
