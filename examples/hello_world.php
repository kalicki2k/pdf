<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\LineStyle;
use Kalle\Pdf\PageSize;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\TextOptions;

$document = new Document();
$document
    ->setTitle('Hello World Example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Text, vector, color and image example')
    ->setKeywords('pdf,example,metadata');

$firstPage = $document->addPage();
$firstPage->drawText('Hello World', 50, 780, 12.0, TextOptions::withColor(Color::rgb(220, 20, 60)));
$firstPage->drawLine(50, 770, 180, 770, 1.5, LineStyle::withColor(Color::rgb(0, 128, 255)));
$firstPage->drawRect(50, 700, 120, 40, 2.0, RectangleStyle::strokeAndFill(
    Color::rgb(255, 250, 200),
    Color::rgb(220, 20, 60)
));
$firstPage->drawImage(__DIR__ . '/assets/sample.jpg', 50, 600, 120, 60);
$firstPage->drawText('kalle/pdf alpha', 50, 760, 18);

$secondPage = $document->addPage(new PageSize(300.0, 500.0));
$secondPage->drawLine(30, 450, 240, 450, 3.0, LineStyle::withColor(Color::rgb(0, 140, 0)));
$secondPage->drawRect(30, 320, 180, 80, 2.5, RectangleStyle::fill(Color::rgb(220, 245, 255)));
$secondPage->drawText('Custom page size', 40, 460, 14);
$secondPage->drawImage(__DIR__ . '/assets/sample.png', 40, 200, 160, 80);

$outputPath = __DIR__ . '/hello_world.pdf';
$bytes = $document->output();

$document->save($outputPath);

printf(
    "PDF with %d pages and %d bytes written to %s.\n",
    $document->pageCount(),
    strlen($bytes),
    $outputPath
);
