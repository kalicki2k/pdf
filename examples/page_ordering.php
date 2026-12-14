<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Document;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\OutlineItem;
use Kalle\Pdf\PageNumberOptions;
use Kalle\Pdf\PageNumberRegion;
use Kalle\Pdf\TableOfContentsOptions;
use Kalle\Pdf\TextAlignment;

$document = (new Document())
    ->setTitle('Page ordering example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Insert and reorder TOC pages after content generation')
    ->setKeywords('pdf,page-order,toc,outline');

$chapterOne = $document->addPage();
$chapterOne->drawText('Chapter 1', 50, 780, 18.0);
$chapterOne->drawText('Introduction', 50, 740, 14.0);

$chapterTwo = $document->addPage();
$chapterTwoAnchor = $chapterTwo->addAnchor(700.0);
$chapterTwo->drawText('Chapter 2', 50, 780, 18.0);
$chapterTwo->drawText('Background', 50, 700, 14.0);

$appendix = $document->addPage();
$appendix->drawText('Appendix', 50, 780, 18.0);

$document->addOutline(
    OutlineItem::toPage('Chapter 1', $chapterOne)->withChildren(
        OutlineItem::toPageAt('Introduction', $chapterOne, 740.0),
        OutlineItem::toAnchor('Background', $chapterTwoAnchor)
    ),
    OutlineItem::toPage('Appendix', $appendix)
);

$document->numberPages(
    PageNumberRegion::of(40, 30, 120, TextAlignment::Center),
    PageNumberOptions::startingAt(1)->withPrefix('No. ')
);

$firstTocPage = $document->addPage();
$secondTocPage = $document->addPage();

$firstResult = $document->drawOutlineTableOfContents(
    $firstTocPage,
    FlowRegion::of(50, 780, 240, 75.0),
    TableOfContentsOptions::default()
        ->withTitle('Table of Contents')
        ->withDottedLeaders()
);

if ($firstResult->continuation() === null) {
    throw new \LogicException('Expected TOC continuation for the page-ordering example.');
}

$document->continueOutlineTableOfContents(
    $firstResult->continuation(),
    $secondTocPage,
    FlowRegion::of(50, 780, 240, 120.0)
);

$document->movePageBefore($firstTocPage, $chapterOne);
$document->movePageBefore($secondTocPage, $chapterOne);

$outputPath = __DIR__ . '/page_ordering.pdf';
$bytes = $document->output();
$document->save($outputPath);

printf(
    "Page-ordering example written to %s (%d bytes). Pages=%d.\n",
    $outputPath,
    strlen($bytes),
    $document->pageCount()
);
