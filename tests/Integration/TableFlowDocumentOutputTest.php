<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\Padding;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\Table;
use Kalle\Pdf\TableCell;
use Kalle\Pdf\TableColumn;
use Kalle\Pdf\TableFlowPlan;
use Kalle\Pdf\TableOptions;
use Kalle\Pdf\TableRow;
use Kalle\Pdf\TextAlignment;
use Kalle\Pdf\TextBlockOptions;
use PHPUnit\Framework\TestCase;

final class TableFlowDocumentOutputTest extends TestCase
{
    public function testOutputSupportsAutomaticTableFlowAcrossPages(): void
    {
        $document = (new Document())
            ->setTitle('Table flow demo')
            ->setAuthor('kalle/pdf tests');

        $startPage = $document->addPage();
        $result = $document->flowTable(
            Table::withColumns(TableColumn::flex(1))
                ->withHeader(TableRow::of(TableCell::text('Item')))
                ->withRows(
                    TableRow::of(TableCell::text('Alpha')),
                    TableRow::of(TableCell::text('Beta')),
                    TableRow::of(TableCell::text('Gamma'))
                ),
            $startPage,
            TableFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 120, 52.8),
                continuation: FlowRegion::of(50, 760, 120, 52.8)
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
        );

        $output = $document->output();

        self::assertTrue($result->isComplete());
        self::assertSame(3, $result->pagesUsed());
        self::assertSame(2, $result->pagesCreated());
        self::assertSame(3, $result->rowCount());
        self::assertTrue($result->headerRendered());
        self::assertSame($output, $document->output());
        self::assertStringStartsWith('%PDF-', $output);
        self::assertStringContainsString('/Title (Table flow demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString('/Count 3', $output);
        self::assertSame(3, substr_count($output, '(Item) Tj'));
        self::assertSame(1, substr_count($output, '(Alpha) Tj'));
        self::assertSame(1, substr_count($output, '(Beta) Tj'));
        self::assertSame(1, substr_count($output, '(Gamma) Tj'));
        self::assertSame(3, substr_count($output, "q\n0.16 0.16 0.16 rg"));
        self::assertSame(3, substr_count($output, "q\n1 w\n1 0 0 RG\n1 1 0 rg"));
        self::assertSame(3, substr_count($output, "q\n0 0 1 rg"));
        self::assertStringEndsWith('%%EOF', $output);
    }

    public function testOutputSupportsAutomaticTableFlowWithEmbeddedFonts(): void
    {
        $document = (new Document())
            ->setTitle('Embedded table flow demo')
            ->setAuthor('kalle/pdf tests');
        $font = $document->registerFont(__DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf');

        $startPage = $document->addPage();
        $result = $document->flowTable(
            Table::withColumns(TableColumn::flex(1))
                ->withRows(
                    TableRow::of(TableCell::text('Mono row one')),
                    TableRow::of(TableCell::text('Mono row two'))
                ),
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

        self::assertTrue($result->isComplete());
        self::assertSame(2, $result->pagesUsed());
        self::assertSame(1, $result->pagesCreated());
        self::assertStringContainsString('/Title (Embedded table flow demo)', $output);
        self::assertStringContainsString('/Subtype /Type0', $output);
        self::assertSame(2, preg_match_all('/<[0-9A-F]+> Tj/', $output));
    }

    public function testOutputPreservesMixedFixedAndFlexColumnsAcrossAutomaticTableFlow(): void
    {
        $document = (new Document())
            ->setTitle('Mixed table flow demo')
            ->setAuthor('kalle/pdf tests');

        $startPage = $document->addPage();
        $result = $document->flowTable(
            Table::withColumns(
                TableColumn::fixed(80),
                TableColumn::flex(1)
            )->withRows(
                TableRow::of(TableCell::text('Alpha'), TableCell::text('Body 1')),
                TableRow::of(TableCell::text('Beta'), TableCell::text('Body 2'))
            ),
            $startPage,
            TableFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 180, 26.4),
                continuation: FlowRegion::of(50, 760, 180, 26.4)
            )
        );

        $output = $document->output();

        self::assertTrue($result->isComplete());
        self::assertSame(2, $result->pagesUsed());
        self::assertStringContainsString('/Title (Mixed table flow demo)', $output);
        self::assertSame(2, substr_count($output, "50 733.6 80 26.4 re\nS"));
        self::assertSame(2, substr_count($output, "130 733.6 100 26.4 re\nS"));
    }
}
