<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Document;
use Kalle\Pdf\LinkRect;
use Kalle\Pdf\LinkTarget;
use Kalle\Pdf\OutlineItem;

$document = (new Document())
    ->setTitle('Navigation Example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Links and outlines')
    ->setKeywords('pdf,navigation,links,outlines');

$firstPage = $document->addPage();
$firstPage->drawText('Open example.com', 50, 780, 14);
$firstPage->drawText('Jump to page 2', 50, 760, 14);
$firstPage->drawText('Jump to page 2 at y=720', 50, 740, 14);
$firstPage->drawText('Jump to section anchor', 50, 720, 14);

$secondPage = $document->addPage();
$sectionAnchor = $secondPage->addAnchor(720.0);
$secondPage->drawText('Destination page', 50, 780, 14);
$secondPage->drawText('Anchored section', 50, 720, 14);

$firstPage->addLink(
    LinkRect::of(50, 776, 140, 18),
    LinkTarget::url('https://example.com')
);
$firstPage->addLink(
    LinkRect::of(50, 756, 120, 18),
    LinkTarget::page($secondPage)
);
$firstPage->addLink(
    LinkRect::of(50, 736, 170, 18),
    LinkTarget::pageAt($secondPage, 720.0)
);
$firstPage->addLink(
    LinkRect::of(50, 716, 160, 18),
    LinkTarget::anchor($sectionAnchor)
);

$document->addOutline(
    OutlineItem::toPage('Overview', $firstPage)->withChildren(
        OutlineItem::toPageAt('Details', $secondPage, 720.0),
        OutlineItem::toAnchor('Section anchor', $sectionAnchor),
        OutlineItem::toUrl('Website', 'https://example.com')
    ),
    OutlineItem::toPage('Destination page top', $secondPage)
);

$outputPath = __DIR__ . '/navigation.pdf';
$bytes = $document->output();

$document->save($outputPath);

printf(
    "Navigation example written to %s (%d bytes). Pages=%d.\n",
    $outputPath,
    strlen($bytes),
    $document->pageCount()
);
