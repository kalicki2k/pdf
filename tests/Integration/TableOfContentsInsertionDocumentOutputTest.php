<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\OutlineItem;
use Kalle\Pdf\Page;
use Kalle\Pdf\PageTemplate;
use Kalle\Pdf\TableOfContentsOptions;
use Kalle\Pdf\TableOfContentsPagePlan;
use PHPUnit\Framework\TestCase;

final class TableOfContentsInsertionDocumentOutputTest extends TestCase
{
    public function testOutputSupportsAutoInsertedVisibleTocPagesBeforeContent(): void
    {
        $document = (new Document())
            ->setTitle('Inserted TOC demo')
            ->setAuthor('kalle/pdf tests');

        $firstContentPage = $document->addPage();
        $firstContentPage->drawText('Chapter 1', 50, 780);
        $firstContentPage->drawText('Introduction', 50, 740);

        $secondContentPage = $document->addPage();
        $secondAnchor = $secondContentPage->addAnchor(700.0);
        $secondContentPage->drawText('Chapter 2', 50, 780);
        $secondContentPage->drawText('Background', 50, 700);

        $thirdContentPage = $document->addPage();
        $thirdContentPage->drawText('Appendix', 50, 780);

        $document->addOutline(
            OutlineItem::toPage('Chapter 1', $firstContentPage)->withChildren(
                OutlineItem::toPageAt('Introduction', $firstContentPage, 740.0),
                OutlineItem::toAnchor('Background', $secondAnchor),
                OutlineItem::toUrl('Website', 'https://example.com')
            ),
            OutlineItem::toPage('Appendix', $thirdContentPage)
        );
        $document->setDefaultPageTemplate(new class () implements PageTemplate {
            public function apply(Page $page): void
            {
                $page->drawText('Inserted TOC Header', 50, 806);
            }
        });

        $result = $document->insertOutlineTableOfContentsBefore(
            $firstContentPage,
            TableOfContentsPagePlan::withRegions(
                FlowRegion::of(50, 780, 240, 75.0),
                FlowRegion::of(50, 780, 240, 120.0)
            ),
            TableOfContentsOptions::default()
                ->withTitle('Table of Contents')
                ->withDottedLeaders()
        );
        $output = $document->output();

        self::assertSame(2, $result->pagesInserted());
        self::assertSame($document->pages()[0], $result->firstTocPage());
        self::assertSame($document->pages()[1], $result->lastTocPage());
        self::assertSame($output, $document->output());
        self::assertStringContainsString('/Title (Inserted TOC demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString('/Count 5', $output);
        self::assertStringContainsString('(Table of Contents) Tj', $output);
        self::assertStringContainsString('(Chapter 1) Tj', $output);
        self::assertStringContainsString('(Introduction) Tj', $output);
        self::assertStringContainsString('(Background) Tj', $output);
        self::assertStringContainsString('(Website) Tj', $output);
        self::assertStringContainsString('(Appendix) Tj', $output);
        self::assertMatchesRegularExpression('/\(\.+\) Tj/', $output);
        self::assertStringContainsString('(3) Tj', $output);
        self::assertStringContainsString('(4) Tj', $output);
        self::assertStringContainsString('(5) Tj', $output);
        self::assertSame(2, substr_count($output, '(Inserted TOC Header) Tj'));
        self::assertGreaterThanOrEqual(5, substr_count($output, '/Subtype /Link'));
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 841\.89\]/', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 740\]/', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 700\]/', $output);
        self::assertStringContainsString('/A << /S /URI /URI (https://example.com) >>', $output);
        self::assertStringEndsWith('%%EOF', $output);
    }
}
