<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Document;
use Kalle\Pdf\LinkRect;
use Kalle\Pdf\LinkTarget;
use Kalle\Pdf\OutlineItem;

$target = (new Document())
    ->setTitle('Document append example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Append one in-memory kalle/pdf document to another')
    ->setKeywords('pdf,document-append,assembly');

$targetIntro = $target->addPage();
$targetIntro->drawText('Target intro', 50, 780, 18.0);
$target->addOutline(OutlineItem::toPage('Target intro', $targetIntro));

$source = new Document();
$sourceFirstPage = $source->addPage();
$sourceSecondPage = $source->addPage();
$sourceAnchor = $sourceSecondPage->addAnchor(700.0);

$sourceFirstPage->drawText('Imported chapter', 50, 780, 18.0);
$sourceFirstPage->drawImage(__DIR__ . '/assets/sample.jpg', 50, 620, 120, 60);
$sourceFirstPage->addLink(
    LinkRect::of(50, 730, 180, 16),
    LinkTarget::anchor($sourceAnchor)
);
$sourceSecondPage->drawText('Imported details', 50, 700, 18.0);
$source->addOutline(OutlineItem::toPage('Imported chapter', $sourceFirstPage));

$appendResult = $target->appendDocument($source);

$outputPath = __DIR__ . '/document_append.pdf';
$bytes = $target->output();
$target->save($outputPath);

printf(
    "Document-append example written to %s (%d bytes). Pages=%d, appended=%d.\n",
    $outputPath,
    strlen($bytes),
    $target->pageCount(),
    $appendResult->pagesAppended()
);
