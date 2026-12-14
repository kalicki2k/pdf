<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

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

$document = (new Document())
    ->setTitle('Table Fragment Example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Manual table continuation example')
    ->setKeywords('pdf,table,pagination');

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
            TableCell::text('Longer item name that should wrap across a narrow row'),
            TableCell::text('1'),
            TableCell::text('$99.00')
        ),
        TableRow::of(
            TableCell::text('Desk lamp'),
            TableCell::text('3'),
            TableCell::text('$18.50')
        )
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
            boxStyle: RectangleStyle::stroke()
        )
    );

$firstPage = $document->addPage();
$firstPage->drawText('Table Fragments', 50, 810, 18.0);

$firstResult = $firstPage->drawTableFragment($table, 50, 780, 400, 93.6, $options);
$continuation = $firstResult->continuation();

$pagesUsed = 1;
$lastResult = $firstResult;

if ($continuation !== null) {
    $pagesUsed = 2;
    $secondPage = $document->addPage();
    $secondPage->drawText('Continuation', 50, 810, 18.0);
    $lastResult = $secondPage->continueTableFragment($continuation, 50, 780, 93.6);
}

$outputPath = __DIR__ . '/table_fragments.pdf';
$bytes = $document->output();

$document->save($outputPath);

printf(
    "Table fragment example written to %s (%d bytes). Pages=%d, first rows=%d, complete=%s.\n",
    $outputPath,
    strlen($bytes),
    $pagesUsed,
    $firstResult->rowCount(),
    $lastResult->isComplete() ? 'yes' : 'no'
);
