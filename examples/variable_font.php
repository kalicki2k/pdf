<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Document;
use Kalle\Pdf\TextOptions;

$document = (new Document())
    ->setTitle('Variable Font Example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Instances of a variable font by the values on its axes')
    ->setKeywords('pdf,font,variable,axis,weight,example');

$fontPath = __DIR__ . '/../tests/Fixtures/fonts/NotoSans-Variable-Subset.ttf';

// A variable font is registered once per location of its axes: the same file is the regular and the bold
// font here, and each is its own embedded font program in the PDF.
$regular = $document->registerFont($fontPath);
$bold = $document->registerFont($fontPath, null, ['wght' => 700.0]);
$light = $document->registerFont($fontPath, null, ['wght' => 250.0]);

foreach ($document->fontVariationAxes($regular) as $tag => $axis) {
    printf(
        "Axis %s from %s to %s around %s%s\n",
        $tag,
        $axis['minimum'],
        $axis['maximum'],
        $axis['default'],
        $axis['hidden'] ? ', hidden from users' : ''
    );
}

$text = 'Variable weight';
$page = $document->addPage();
$page->drawText($text, 50, 780, 14.0, TextOptions::withFont($light));
$page->drawText($text, 50, 760, 14.0, TextOptions::withFont($regular));
$page->drawText($text, 50, 740, 14.0, TextOptions::withFont($bold));

$outputPath = __DIR__ . '/variable_font.pdf';
$bytes = $document->output();

$document->save($outputPath);

printf(
    "PDF with one variable font at three weights and %d bytes written to %s. Widths of \"%s\": 250=%.4fpt, 400=%.4fpt, 700=%.4fpt.\n",
    strlen($bytes),
    $outputPath,
    $text,
    $document->measureTextWidth($text, 14.0, TextOptions::withFont($light)),
    $document->measureTextWidth($text, 14.0, TextOptions::withFont($regular)),
    $document->measureTextWidth($text, 14.0, TextOptions::withFont($bold))
);
