<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Document;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\OutlineItem;
use Kalle\Pdf\TableOfContentsOptions;

$document = (new Document())
    ->setTitle('Visible TOC Example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Rendered table of contents from the outline tree')
    ->setKeywords('pdf,navigation,toc,outlines');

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

$firstTocPage = $document->addPage();
$firstResult = $document->drawOutlineTableOfContents(
    $firstTocPage,
    FlowRegion::of(50, 780, 240, 75.0),
    TableOfContentsOptions::default()
        ->withTitle('Table of Contents')
        ->withDottedLeaders()
);

$pagesUsed = 1;
$lastResult = $firstResult;

if ($firstResult->continuation() !== null) {
    $pagesUsed = 2;
    $secondTocPage = $document->addPage();
    $lastResult = $document->continueOutlineTableOfContents(
        $firstResult->continuation(),
        $secondTocPage,
        FlowRegion::of(50, 780, 240, 120.0)
    );
}

$outputPath = __DIR__ . '/outline_toc.pdf';
$bytes = $document->output();

$document->save($outputPath);

printf(
    "Visible TOC example written to %s (%d bytes). Pages=%d, first entries=%d, complete=%s.\n",
    $outputPath,
    strlen($bytes),
    $pagesUsed,
    $firstResult->entryCount(),
    $lastResult->isComplete() ? 'yes' : 'no'
);
