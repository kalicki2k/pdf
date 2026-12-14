<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\Padding;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\TextBlockOptions;

$document = (new Document())
    ->setTitle('Text Block Fragment Example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Manual text block continuation example')
    ->setKeywords('pdf,text block,fragment,pagination');

$options = new TextBlockOptions(
    color: Color::rgb(0, 0, 255),
    padding: Padding::uniform(10.0),
    boxStyle: RectangleStyle::fill(Color::rgb(255, 255, 210))
);

$firstPage = $document->addPage();
$firstPage->drawText('Manual continuation', 50, 810, 18.0);
$firstResult = $firstPage->drawTextBlockFragment(
    'Alpha Beta Gamma Delta Epsilon Zeta Eta Theta',
    50,
    780,
    90,
    48.8,
    $options
);

$secondResult = null;
$continuation = $firstResult->continuation();
if ($continuation !== null) {
    $secondPage = $document->addPage();
    $secondPage->drawText('Continuation page', 50, 810, 18.0);
    $secondResult = $secondPage->continueTextBlockFragment($continuation, 50, 780, 48.8);
}

$outputPath = __DIR__ . '/text_block_fragments.pdf';
$bytes = $document->output();

$document->save($outputPath);

printf(
    "Fragment example written to %s (%d bytes). First page lines=%d, second page lines=%d.\n",
    $outputPath,
    strlen($bytes),
    $firstResult->lineCount(),
    $secondResult?->lineCount() ?? 0
);
