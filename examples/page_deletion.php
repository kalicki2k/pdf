<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Document;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\OutlineItem;
use Kalle\Pdf\TableOfContentsOptions;
use Kalle\Pdf\TableOfContentsPagePlan;

$document = (new Document())
    ->setTitle('Page deletion example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Delete one unreferenced page after TOC insertion')
    ->setKeywords('pdf,page-deletion,toc,outline');

$chapterOne = $document->addPage();
$chapterOne->drawText('Chapter 1', 50, 780, 18.0);

$chapterTwo = $document->addPage();
$backgroundAnchor = $chapterTwo->addAnchor(700.0);
$chapterTwo->drawText('Background', 50, 700, 14.0);

$appendix = $document->addPage();
$appendix->drawText('Appendix', 50, 780, 18.0);

$document->addOutline(
    OutlineItem::toPage('Chapter 1', $chapterOne)->withChildren(
        OutlineItem::toAnchor('Background', $backgroundAnchor),
        OutlineItem::toUrl('Website', 'https://example.com/docs')
    )
);

$tocResult = $document->insertOutlineTableOfContentsBefore(
    $chapterOne,
    TableOfContentsPagePlan::withRegions(
        FlowRegion::of(50, 780, 240, 90.0),
        FlowRegion::of(50, 780, 240, 120.0)
    ),
    TableOfContentsOptions::default()
        ->withTitle('Contents')
        ->withDottedLeaders()
);

$document->removePage($appendix);

$outputPath = __DIR__ . '/page_deletion.pdf';
$bytes = $document->output();
$document->save($outputPath);

printf(
    "Page-deletion example written to %s (%d bytes). Pages=%d, tocPages=%d.\n",
    $outputPath,
    strlen($bytes),
    $document->pageCount(),
    $tocResult->pagesInserted()
);
