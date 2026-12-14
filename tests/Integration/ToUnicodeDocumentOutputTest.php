<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\LinkRect;
use Kalle\Pdf\LinkTarget;
use Kalle\Pdf\OutlineItem;
use Kalle\Pdf\PageNumberOptions;
use Kalle\Pdf\PageNumberRegion;
use Kalle\Pdf\Table;
use Kalle\Pdf\TableCell;
use Kalle\Pdf\TableColumn;
use Kalle\Pdf\TableOptions;
use Kalle\Pdf\TableRow;
use Kalle\Pdf\TextAlignment;
use Kalle\Pdf\TextBlockOptions;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

final class ToUnicodeDocumentOutputTest extends TestCase
{
    public function testOutputIncludesToUnicodeForMixedDocumentStructures(): void
    {
        $document = new Document();
        $font = $document->registerFont(__DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf');

        $firstPage = $document->addPage();
        $firstPage->drawText('Overview', 50, 805);
        $firstPage->drawTextBlock(
            "Łódź mit Euro €\nund Żółć.",
            50,
            780,
            240,
            new TextBlockOptions(font: $font)
        );
        $firstPage->addLink(LinkRect::of(50, 760, 120, 16), LinkTarget::url('https://example.com'));

        $table = Table::withColumns(
            TableColumn::flex(2),
            TableColumn::flex(1)
        )->withRows(
            TableRow::of(
                TableCell::text('Miasto Łódź'),
                TableCell::text('12')
            )
        );

        $secondPage = $document->addPage();
        $secondPage->drawTable(
            $table,
            50,
            760,
            220,
            TableOptions::default()->withBodyCellOptions(
                new TextBlockOptions(
                    font: $font,
                    color: Color::rgb(10, 20, 30)
                )
            )
        );

        $document
            ->addOutline(
                OutlineItem::toPage('Einführung', $firstPage),
                OutlineItem::toPage('Tabelle', $secondPage)
            )
            ->numberPages(
                PageNumberRegion::of(50, 30, 220, TextAlignment::Center),
                PageNumberOptions::startingAt(1)->withTextOptions(TextOptions::withFont($font))
            );

        $output = $document->output();

        self::assertSame($output, $document->output());
        self::assertSame(2, substr_count($output, '/ToUnicode'));
        self::assertStringContainsString('/Outlines', $output);
        self::assertStringContainsString('/Annots [', $output);
        self::assertStringContainsString('<20AC>', $output);
        self::assertStringContainsString('<0141>', $output);
        self::assertStringContainsString('<017B>', $output);
        self::assertStringContainsString('/Subtype /Type0', $output);
        self::assertStringContainsString('/BaseFont /Helvetica', $output);
    }
}
