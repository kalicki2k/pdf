<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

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

$document = (new Document())
    ->setTitle('Content Flow Example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Mixed-content flow example')
    ->setKeywords('pdf,content-flow,table,text,image');

$startPage = $document->addPage();

$result = $document->flowContent(
    ContentSequence::of(
        TextContentBlock::of(
            'Introduction paragraph for the mixed-content flow helper.',
            new TextBlockOptions(
                color: Color::rgb(0, 0, 255),
                padding: Padding::uniform(10.0),
                boxStyle: RectangleStyle::fill(Color::rgb(255, 255, 0))
            )
        ),
        SpacerBlock::height(12.0),
        ImageContentBlock::fromPath(
            __DIR__ . '/assets/sample.png',
            ImageBlockOptions::fitToRegionWidth()
                ->withMaxHeight(90.0)
                ->withAlignment(TextAlignment::Center)
        ),
        SpacerBlock::height(12.0),
        TableContentBlock::of(
            Table::withColumns(
                TableColumn::flex(1),
                TableColumn::fixed(60),
                TableColumn::fixed(90)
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
        first: FlowRegion::of(50, 780, 400, 160.0),
        continuation: FlowRegion::of(50, 780, 400, 160.0)
    )
);

$outputPath = __DIR__ . '/content_flow.pdf';
$bytes = $document->output();

$document->save($outputPath);

printf(
    "Content flow example written to %s (%d bytes). Pages=%d, created=%d, blocks=%d.\n",
    $outputPath,
    strlen($bytes),
    $result->pagesUsed(),
    $result->pagesCreated(),
    $result->blocksCompleted()
);
