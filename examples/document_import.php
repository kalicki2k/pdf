<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Document;
use Kalle\Pdf\DocumentImportPlacement;
use Kalle\Pdf\DocumentPageSelection;

$source = new Document();
$source->addPage()->drawText('Source page one', 50, 780, 18.0);
$source->addPage()->drawText('Source page two', 50, 780, 18.0);
$source->addPage()->drawText('Source page three', 50, 780, 18.0);

$target = (new Document())
    ->setTitle('Selective document import example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Import selected pages from another in-memory document')
    ->setKeywords('pdf,document-import,assembly');

$cover = $target->addPage();
$cover->drawText('Cover page', 50, 780, 18.0);
$appendix = $target->addPage();
$appendix->drawText('Appendix page', 50, 780, 18.0);

$result = $target->importDocument(
    $source,
    DocumentPageSelection::between(2, 3),
    DocumentImportPlacement::before($appendix)
);
$result->lastAppendedPage()?->drawText('Stamped after import', 50, 60, 12.0);

$outputPath = __DIR__ . '/document_import.pdf';
$bytes = $target->output();
$target->save($outputPath);

printf(
    "Selective-document-import example written to %s (%d bytes). Pages=%d, imported=%d.\n",
    $outputPath,
    strlen($bytes),
    $target->pageCount(),
    $result->pagesAppended()
);
