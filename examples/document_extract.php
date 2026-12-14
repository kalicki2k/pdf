<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Document;
use Kalle\Pdf\DocumentPageSelection;

$source = (new Document())
    ->setTitle('Source document')
    ->setAuthor('kalle/pdf')
    ->setSubject('Source for extraction example')
    ->setKeywords('pdf,document-extract,source');

$source->addPage()->drawText('Source page one', 50, 780, 18.0);
$source->addPage()->drawText('Source page two', 50, 780, 18.0);
$source->addPage()->drawText('Source page three', 50, 780, 18.0);

$extracted = $source->extractPages(DocumentPageSelection::between(2, 3));
$extracted->setTitle('Extracted document');
$extracted->pages()[1]->drawText('Stamped after extraction', 50, 60, 12.0);

$outputPath = __DIR__ . '/document_extract.pdf';
$bytes = $extracted->output();
$extracted->save($outputPath);

printf(
    "Document-extract example written to %s (%d bytes). Source pages=%d, extracted pages=%d.\n",
    $outputPath,
    strlen($bytes),
    $source->pageCount(),
    $extracted->pageCount()
);
