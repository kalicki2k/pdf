<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Document;
use Kalle\Pdf\PdfImportPlacement;
use Kalle\Pdf\PdfPageSelection;

$source = (new Document())
    ->setTitle('External source example')
    ->setAuthor('kalle/pdf');

$sourceFirstPage = $source->addPage();
$sourceSecondPage = $source->addPage();
$sourceThirdPage = $source->addPage();
$sourceFirstPage->drawText('Imported from disk', 50, 780, 18.0);
$sourceFirstPage->drawText('This source PDF is generated first and then appended by path.', 50, 740, 12.0);
$sourceSecondPage->drawText('Selected second page', 50, 700, 18.0);
$sourceThirdPage->drawText('Selected third page', 50, 700, 18.0);

$sourcePath = __DIR__ . '/pdf_append_source.pdf';
$source->save($sourcePath);

$document = (new Document())
    ->setTitle('Selective external PDF import example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Import selected pages from an existing PDF file')
    ->setKeywords('pdf,external-import,selective-import');

$cover = $document->addPage();
$cover->drawText('Cover page', 50, 780, 18.0);
$appendix = $document->addPage();
$appendix->drawText('Appendix page', 50, 780, 18.0);

$result = $document->importPdf(
    $sourcePath,
    PdfPageSelection::between(2, 3),
    PdfImportPlacement::before($appendix)
);
$result->firstAppendedPage()?->drawText('Stamped after selective import', 50, 60, 12.0);

$outputPath = __DIR__ . '/pdf_append.pdf';
$bytes = $document->output();
$document->save($outputPath);

printf(
    "Selective-external-PDF-import example written to %s (%d bytes). Source=%s. Pages=%d, imported=%d.\n",
    $outputPath,
    strlen($bytes),
    $sourcePath,
    $document->pageCount(),
    $result->pagesAppended()
);
