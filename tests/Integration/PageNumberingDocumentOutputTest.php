<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\Page;
use Kalle\Pdf\PageNumberOptions;
use Kalle\Pdf\PageNumberRegion;
use Kalle\Pdf\PageSelection;
use Kalle\Pdf\PageTemplate;
use Kalle\Pdf\TextAlignment;
use Kalle\Pdf\TextFlowPlan;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

final class PageNumberingDocumentOutputTest extends TestCase
{
    public function testOutputSupportsDocumentLevelPageNumberingAcrossExistingPages(): void
    {
        $document = (new Document())
            ->setTitle('Page numbering demo')
            ->setAuthor('kalle/pdf tests')
            ->setDefaultPageTemplate(new class () implements PageTemplate {
                public function apply(Page $page): void
                {
                    $page->drawText('Static Header', 50, 810, 12.0, TextOptions::withColor(Color::rgb(220, 20, 60)));
                }
            });

        $coverPage = $document->addPage();
        $coverPage->drawText('Cover', 50, 760, 12.0);
        $startPage = $document->addPage();
        $document->flowTextBlock(
            'Alpha Beta Gamma Delta',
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

        $output = $document->output();

        self::assertSame(2, $result->pagesNumbered());
        self::assertSame(1, $result->firstNumber());
        self::assertSame(2, $result->lastNumber());
        self::assertSame($output, $document->output());
        self::assertStringStartsWith('%PDF-', $output);
        self::assertStringContainsString('/Title (Page numbering demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString('/Count 3', $output);
        self::assertSame(3, substr_count($output, '(Static Header) Tj'));
        self::assertSame(2, substr_count($output, "q\n0.35 0.35 0.35 rg"));
        self::assertSame(0, substr_count($output, '(Page 3) Tj'));
        self::assertSame(1, substr_count($output, '(Page 1 of 2) Tj'));
        self::assertSame(1, substr_count($output, '(Page 2 of 2) Tj'));
        self::assertStringContainsString('(Cover) Tj', $output);
        self::assertStringContainsString('(Alpha) Tj', $output);
        self::assertStringContainsString('(Delta) Tj', $output);
        self::assertStringEndsWith('%%EOF', $output);
    }
}
