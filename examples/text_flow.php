<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\Padding;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\TextAlignment;
use Kalle\Pdf\TextBlockOptions;
use Kalle\Pdf\TextFlowPlan;

$document = (new Document())
    ->setTitle('Document Text Flow Example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Automatic multi-page text flow example')
    ->setKeywords('pdf,text flow,pagination,auto');

$startPage = $document->addPage();
$startPage->drawText('Automatic text flow', 50, 810, 18.0);

$result = $document->flowTextBlock(
    'Alpha Beta Gamma Alpha Beta Gamma Alpha Beta Gamma',
    $startPage,
    TextFlowPlan::withRegions(
        first: FlowRegion::of(50, 780, 45, 48.8),
        continuation: FlowRegion::of(50, 780, 45, 48.8)
    ),
    new TextBlockOptions(
        alignment: TextAlignment::Center,
        color: Color::rgb(0, 0, 255),
        padding: Padding::uniform(10.0),
        boxStyle: RectangleStyle::fill(Color::rgb(255, 255, 210))
    )
);

$outputPath = __DIR__ . '/text_flow.pdf';
$bytes = $document->output();

$document->save($outputPath);

printf(
    "Text flow example written to %s (%d bytes). Pages used=%d, pages created=%d, lines=%d.\n",
    $outputPath,
    strlen($bytes),
    $result->pagesUsed(),
    $result->pagesCreated(),
    $result->lineCount()
);
