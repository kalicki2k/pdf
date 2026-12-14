<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\PageNumberOptions;
use Kalle\Pdf\PageNumberRegion;
use Kalle\Pdf\PageSelection;
use Kalle\Pdf\TextAlignment;
use Kalle\Pdf\TextFlowPlan;
use Kalle\Pdf\TextOptions;

$document = (new Document())
    ->setTitle('Page Numbering Example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Eager page numbering example')
    ->setKeywords('pdf,page numbers,numbering');

$coverPage = $document->addPage();
$coverPage->drawText('Cover page', 50, 760, 18.0);

$startPage = $document->addPage();
$document->flowTextBlock(
    'Alpha Beta Gamma Delta Alpha Beta Gamma Delta',
    $startPage,
    TextFlowPlan::withRegions(
        first: FlowRegion::of(50, 760, 45, 28.8),
        continuation: FlowRegion::of(50, 760, 45, 28.8)
    )
);

$result = $document->numberPages(
    PageNumberRegion::of(40, 30, 515.28, TextAlignment::Center),
    PageNumberOptions::startingAt(1)
        ->withPrefix('Page ')
        ->withCurrentOfTotal(' of ')
        ->forSelection(PageSelection::from(2))
        ->withTextOptions(TextOptions::withColor(Color::rgb(90, 90, 90)))
);

$outputPath = __DIR__ . '/page_numbers.pdf';
$bytes = $document->output();

$document->save($outputPath);

printf(
    "Page numbering example written to %s (%d bytes). Numbered pages=%d, range=%d-%d.\n",
    $outputPath,
    strlen($bytes),
    $result->pagesNumbered(),
    $result->firstNumber(),
    $result->lastNumber()
);
