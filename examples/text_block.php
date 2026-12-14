<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\Padding;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\TextAlignment;
use Kalle\Pdf\TextBlockOptions;

$document = (new Document())
    ->setTitle('Text Block Example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Wrapped text block box-model example')
    ->setKeywords('pdf,text block,wrapping,alignment,padding,border,background');

$page = $document->addPage();

$page->drawText('Text blocks', 50, 800, 18.0);

$leftResult = $page->drawTextBlock(
    'Left aligned text wraps on spaces and preserves explicit line order.',
    60,
    720,
    160,
    new TextBlockOptions(
        fontSize: 12.0,
        lineHeight: 15.0,
        padding: Padding::uniform(10.0),
        boxStyle: RectangleStyle::fill(Color::rgb(255, 250, 210))
    )
);

$centerResult = $page->drawTextBlock(
    "Center aligned\nwrapped block",
    270,
    720,
    160,
    new TextBlockOptions(
        fontSize: 12.0,
        lineHeight: 15.0,
        alignment: TextAlignment::Center,
        color: Color::rgb(0, 90, 200),
        padding: Padding::symmetric(8.0, 12.0),
        boxStyle: RectangleStyle::stroke(Color::rgb(220, 20, 60))
    )
);

$rightResult = $page->drawTextBlock(
    'Right aligned text uses the same measurement path as drawText().',
    60,
    560,
    160,
    new TextBlockOptions(
        fontSize: 12.0,
        lineHeight: 15.0,
        alignment: TextAlignment::Right,
        color: Color::rgb(255, 255, 255),
        padding: Padding::of(6.0, 10.0, 12.0, 14.0),
        boxStyle: RectangleStyle::strokeAndFill(
            Color::rgb(220, 245, 220),
            Color::rgb(0, 120, 0)
        )
    )
);

$outputPath = __DIR__ . '/text_block.pdf';
$bytes = $document->output();

$document->save($outputPath);

printf(
    "Text block example written to %s (%d bytes). Lines: left=%d, center=%d, right=%d. Outer heights: %.1f / %.1f / %.1f.\n",
    $outputPath,
    strlen($bytes),
    $leftResult->lineCount(),
    $centerResult->lineCount(),
    $rightResult->lineCount(),
    $leftResult->outerHeight(),
    $centerResult->outerHeight(),
    $rightResult->outerHeight()
);
