<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Document;
use Kalle\Pdf\LinkRect;
use Kalle\Pdf\LinkTarget;

$document = (new Document())
    ->setTitle('Page duplication example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Duplicate one existing page within the same document')
    ->setKeywords('pdf,page-duplication,document-structure');

$catalogPage = $document->addPage();
$detailsPage = $document->addPage();

$catalogPage->drawText('Catalog sheet', 50, 780, 18.0);
$catalogPage->drawText('Click to jump to the detail page.', 50, 740, 12.0);
$catalogPage->drawImage(__DIR__ . '/assets/sample.jpg', 50, 620, 120, 60);
$catalogPage->addLink(
    LinkRect::of(50, 730, 180, 16),
    LinkTarget::pageAt($detailsPage, 720.0)
);

$detailsPage->drawText('Details', 50, 720, 18.0);

$duplicatePage = $document->duplicatePageAfter($catalogPage);
$duplicatePage->drawText('Duplicated copy', 50, 700, 12.0);

$outputPath = __DIR__ . '/page_duplication.pdf';
$bytes = $document->output();
$document->save($outputPath);

printf(
    "Page-duplication example written to %s (%d bytes). Pages=%d.\n",
    $outputPath,
    strlen($bytes),
    $document->pageCount()
);
