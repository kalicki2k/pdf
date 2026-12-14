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
    ->setTitle('Table Example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Structured table rendering example')
    ->setKeywords('pdf,table,layout');

$page = $document->addPage();
$page->drawText('Product Table', 50, 810, 18.0);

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
            TableCell::text('Longer item name that should wrap'),
            TableCell::text('1'),
            TableCell::text('$99.00')
        )
    );

$result = $page->drawTable(
    $table,
    50,
    780,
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
                padding: Padding::uniform(6.0),
                color: Color::rgb(0, 0, 255),
                boxStyle: RectangleStyle::stroke()
            )
        )
);

$outputPath = __DIR__ . '/table.pdf';
$bytes = $document->output();

$document->save($outputPath);

printf(
    "Table example written to %s (%d bytes). Rows=%d, header=%s, height=%.1f.\n",
    $outputPath,
    strlen($bytes),
    $result->rowCount(),
    $result->headerRendered() ? 'yes' : 'no',
    $result->height()
);
