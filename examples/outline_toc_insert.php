<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Document;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\OutlineItem;
use Kalle\Pdf\TableOfContentsOptions;
use Kalle\Pdf\TableOfContentsPagePlan;

$document = (new Document())
    ->setTitle('Inserted TOC Example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Auto-inserted visible TOC pages')
    ->setKeywords('pdf,toc,outlines,page-insertion');

$chapterOne = $document->addPage();
$chapterOne->drawText('Chapter 1', 50, 780, 18.0);
$chapterOne->drawText('Introduction', 50, 740, 14.0);

$chapterTwo = $document->addPage();
$chapterTwoAnchor = $chapterTwo->addAnchor(700.0);
$chapterTwo->drawText('Chapter 2', 50, 780, 18.0);
$chapterTwo->drawText('Background section', 50, 700, 14.0);

$appendix = $document->addPage();
$appendix->drawText('Appendix', 50, 780, 18.0);

$document->addOutline(
    OutlineItem::toPage('Chapter 1', $chapterOne)->withChildren(
        OutlineItem::toPageAt('Introduction', $chapterOne, 740.0),
        OutlineItem::toAnchor('Background', $chapterTwoAnchor),
        OutlineItem::toUrl('Project website', 'https://example.com')
    ),
    OutlineItem::toPage('Appendix', $appendix)
);

$result = $document->insertOutlineTableOfContentsBefore(
    $chapterOne,
    TableOfContentsPagePlan::withRegions(
        FlowRegion::of(50, 780, 240, 75.0),
        FlowRegion::of(50, 780, 240, 120.0)
    ),
    TableOfContentsOptions::default()
        ->withTitle('Table of Contents')
        ->withDottedLeaders()
);

$outputPath = __DIR__ . '/outline_toc_insert.pdf';
$bytes = $document->output();
$document->save($outputPath);

printf(
    "Inserted TOC example written to %s (%d bytes). TOC pages=%d, empty=%s.\n",
    $outputPath,
    strlen($bytes),
    $result->pagesInserted(),
    $result->isEmpty() ? 'yes' : 'no'
);
