<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Document;
use Kalle\Pdf\TextOptions;

$document = (new Document())
    ->setTitle('Embedded Font Example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Embedded TrueType UTF-8 font example')
    ->setKeywords('pdf,font,ttf,example');

$fontPath = __DIR__ . '/../tests/Fixtures/fonts/NotoMono-Regular.ttf';
$font = $document->registerFont($fontPath);
$helveticaWidth = $document->measureTextWidth('Built-in Helvetica', 14.0);
$embeddedWidth = $document->measureTextWidth('Łódź / Žluť', 14.0, TextOptions::withFont($font));

$page = $document->addPage();
$page->drawText('Built-in Helvetica', 50, 780, 14.0);
$page->drawText('Łódź / Žluť', 50, 740, 14.0, TextOptions::withFont($font));
$page->drawLine(50, 730, 220, 730, 1.5);
$page->drawRect(50, 650, 170, 40, 2.0);

$outputPath = __DIR__ . '/embedded_font.pdf';
$bytes = $document->output();

$document->save($outputPath);

printf(
    "PDF with embedded TTF UTF-8 text and %d bytes written to %s. Widths: Helvetica=%.4fpt, Embedded=%.4fpt.\n",
    strlen($bytes),
    $outputPath,
    $helveticaWidth,
    $embeddedWidth
);
