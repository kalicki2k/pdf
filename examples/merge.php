<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Document;
use Kalle\Pdf\MergeSource;
use Kalle\Pdf\PdfPageSelection;

$sourcePdf = new Document();
$sourcePdf->addPage()->drawText('External page one', 50, 780, 18.0);
$sourcePdf->addPage()->drawText('External page two', 50, 780, 18.0);
$sourcePdf->addPage()->drawText('External page three', 50, 780, 18.0);
$sourcePdfPath = __DIR__ . '/merge_source.pdf';
$sourcePdf->save($sourcePdfPath);

$appendix = new Document();
$appendix->addPage()->drawText('Appendix section', 50, 780, 18.0);

$target = (new Document())
    ->setTitle('Merge example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Merge multiple sources in one deterministic operation')
    ->setKeywords('pdf,merge,assembly');

$cover = $target->addPage();
$cover->drawText('Cover page', 50, 780, 18.0);

$result = $target->merge(
    MergeSource::document($appendix),
    MergeSource::pdf($sourcePdfPath, PdfPageSelection::pages(3, 1))
);
$result->lastAppendedPage()?->drawText('Stamped after merge', 50, 60, 12.0);

$outputPath = __DIR__ . '/merge.pdf';
$bytes = $target->output();
$target->save($outputPath);

printf(
    "Merge example written to %s (%d bytes). Source=%s. Pages=%d, sources=%d, appended=%d.\n",
    $outputPath,
    strlen($bytes),
    $sourcePdfPath,
    $target->pageCount(),
    $result->sourcesMerged(),
    $result->pagesAppended()
);
