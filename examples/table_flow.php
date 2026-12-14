<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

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

$document = (new Document())
    ->setTitle('Table Flow Example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Automatic table flow example')
    ->setKeywords('pdf,table,flow');

$startPage = $document->addPage();
$startPage->drawText('Table Flow', 50, 810, 18.0);

$table = Table::withColumns(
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
        ),
        TableRow::of(
            TableCell::text('Desk lamp'),
            TableCell::text('3'),
            TableCell::text('$18.50')
        )
    );

$result = $document->flowTable(
    $table,
    $startPage,
    TableFlowPlan::withRegions(
        first: FlowRegion::of(50, 780, 400, 79.2),
        continuation: FlowRegion::of(50, 780, 400, 93.6)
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

$outputPath = __DIR__ . '/table_flow.pdf';
$bytes = $document->output();

$document->save($outputPath);

printf(
    "Table flow example written to %s (%d bytes). Pages=%d, created=%d, rows=%d.\n",
    $outputPath,
    strlen($bytes),
    $result->pagesUsed(),
    $result->pagesCreated(),
    $result->rowCount()
);
