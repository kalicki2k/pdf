<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\LineStyle;
use Kalle\Pdf\Page;
use Kalle\Pdf\PageTemplate;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\TextFlowPlan;
use Kalle\Pdf\TextOptions;

$document = (new Document())
    ->setTitle('Page Template Example')
    ->setAuthor('kalle/pdf')
    ->setSubject('Static repeated page decoration example')
    ->setKeywords('pdf,page template,header,flow')
    ->setDefaultPageTemplate(new class implements PageTemplate {
        public function apply(Page $page): void
        {
            $page->drawRect(36, 786, 523.28, 28, 1.0, RectangleStyle::fill(Color::rgb(245, 245, 245)));
            $page->drawText('Static Header', 50, 800, 12.0, TextOptions::withColor(Color::rgb(220, 20, 60)));
            $page->drawLine(50, 784, 545.28, 784, 0.75, LineStyle::withColor(Color::rgb(0, 0, 255)));
        }
    });

$firstPage = $document->addPage();
$firstPage->drawText('Manually added page', 50, 740, 12.0);

$flowStart = $document->addPage();
$result = $document->flowTextBlock(
    'Alpha Beta Gamma Delta Alpha Beta Gamma Delta',
    $flowStart,
    TextFlowPlan::withRegions(
        first: FlowRegion::of(50, 760, 45, 28.8),
        continuation: FlowRegion::of(50, 760, 45, 28.8)
    )
);

$outputPath = __DIR__ . '/page_template.pdf';
$bytes = $document->output();

$document->save($outputPath);

printf(
    "Page template example written to %s (%d bytes). Pages=%d, flow-created=%d.\n",
    $outputPath,
    strlen($bytes),
    $document->pageCount(),
    $result->pagesCreated()
);
