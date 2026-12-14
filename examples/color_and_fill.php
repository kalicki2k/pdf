<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\LineStyle;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\TextBlockOptions;
use Kalle\Pdf\TextOptions;

$document = (new Document())
    ->setTitle('Color and Fill Example')
    ->setAuthor('kalle/pdf')
    ->setSubject('RGB text and vector styling example')
    ->setKeywords('pdf,color,fill,vector,text');

$page = $document->addPage();
$page->drawText('Colored text', 50, 790, 18.0, TextOptions::withColor(Color::rgb(220, 20, 60)));
$page->drawTextBlock(
    'Wrapped text blocks reuse the same text-color path.',
    50,
    755,
    200,
    new TextBlockOptions(color: Color::rgb(0, 90, 200))
);
$page->drawLine(50, 700, 220, 700, 2.0, LineStyle::withColor(Color::rgb(0, 128, 255)));
$page->drawRect(50, 620, 140, 50, 2.0, RectangleStyle::fill(Color::rgb(255, 245, 120)));
$page->drawRect(
    220,
    620,
    140,
    50,
    2.0,
    RectangleStyle::strokeAndFill(Color::rgb(220, 255, 220), Color::rgb(0, 140, 0))
);

$outputPath = __DIR__ . '/color_and_fill.pdf';
$bytes = $document->output();

$document->save($outputPath);

printf(
    "Color example written to %s (%d bytes).\n",
    $outputPath,
    strlen($bytes)
);
