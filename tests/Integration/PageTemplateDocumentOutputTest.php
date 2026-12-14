<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\LineStyle;
use Kalle\Pdf\Page;
use Kalle\Pdf\PageTemplate;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\TextFlowPlan;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

final class PageTemplateDocumentOutputTest extends TestCase
{
    public function testOutputRepeatsDefaultPageTemplateAcrossRegularAndFlowPages(): void
    {
        $document = (new Document())
            ->setTitle('Template demo')
            ->setAuthor('kalle/pdf tests')
            ->setDefaultPageTemplate(new class () implements PageTemplate {
                public function apply(Page $page): void
                {
                    $page->drawRect(36, 786, 523.28, 28, 1.0, RectangleStyle::fill(Color::rgb(245, 245, 245)));
                    $page->drawText('Static Header', 50, 800, 12.0, TextOptions::withColor(Color::rgb(220, 20, 60)));
                    $page->drawLine(50, 784, 545.28, 784, 0.75, LineStyle::withColor(Color::rgb(0, 0, 255)));
                }
            });

        $firstPage = $document->addPage();
        $firstPage->drawText('Manual page', 50, 740, 12.0);

        $flowStart = $document->addPage();
        $result = $document->flowTextBlock(
            'Alpha Beta Gamma Delta',
            $flowStart,
            TextFlowPlan::withRegions(
                first: FlowRegion::of(50, 760, 45, 28.8),
                continuation: FlowRegion::of(50, 760, 45, 28.8)
            )
        );

        $output = $document->output();

        self::assertTrue($result->isComplete());
        self::assertSame(2, $result->pagesUsed());
        self::assertSame(1, $result->pagesCreated());
        self::assertSame(3, $document->pageCount());
        self::assertSame($output, $document->output());
        self::assertStringContainsString('/Title (Template demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString('/Count 3', $output);
        self::assertSame(3, substr_count($output, '(Static Header) Tj'));
        self::assertSame(3, substr_count($output, "q\n0.75 w\n0 0 1 RG\n50 784 m\n545.28 784 l\nS\nQ"));
        self::assertSame(3, substr_count($output, "q\n0.96 0.96 0.96 rg\n36 786 523.28 28 re\nf\nQ"));
        self::assertStringContainsString('(Manual page) Tj', $output);
        self::assertStringContainsString('(Alpha) Tj', $output);
        self::assertStringContainsString('(Delta) Tj', $output);
        self::assertStringEndsWith('%%EOF', $output);
    }
}
