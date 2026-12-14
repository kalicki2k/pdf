<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\OutlineItem;
use Kalle\Pdf\Page;
use Kalle\Pdf\PageTemplate;
use Kalle\Pdf\TableOfContentsOptions;
use Kalle\Pdf\TableOfContentsPagePlan;
use PHPUnit\Framework\TestCase;

final class TableOfContentsInsertionTest extends TestCase
{
    public function testInsertOutlineTableOfContentsBeforeInsertsOnePageBeforeFirstContentPage(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $secondPage = $document->addPage();
        $document->addOutline(
            OutlineItem::toPage('Introduction', $firstPage),
            OutlineItem::toPage('Appendix', $secondPage)
        );

        $result = $document->insertOutlineTableOfContentsBefore(
            $firstPage,
            TableOfContentsPagePlan::withRegions(
                FlowRegion::of(50, 780, 220, 200.0),
                FlowRegion::of(50, 780, 220, 200.0)
            )
        );
        $output = $document->output();

        self::assertFalse($result->isEmpty());
        self::assertSame(1, $result->pagesInserted());
        self::assertSame($result->firstTocPage(), $result->lastTocPage());
        self::assertSame([$result->firstTocPage(), $firstPage, $secondPage], $document->pages());
        self::assertStringContainsString('(Contents) Tj', $output);
        self::assertStringContainsString('(2) Tj', $output);
        self::assertStringContainsString('(3) Tj', $output);
    }

    public function testInsertOutlineTableOfContentsBeforeSupportsMultiPageStableFinalPageNumbers(): void
    {
        $document = new Document();
        $pages = [];

        for ($index = 1; $index <= 9; ++$index) {
            $page = $document->addPage();
            $page->drawText(sprintf('Content %d', $index), 50, 780);
            $pages[] = $page;
        }

        $document->addOutline(
            OutlineItem::toPage('Section 1', $pages[0]),
            OutlineItem::toPage('Section 2', $pages[1]),
            OutlineItem::toPage('Section 3', $pages[2]),
            OutlineItem::toPage('Section 4', $pages[3]),
            OutlineItem::toPage('Section 5', $pages[4]),
            OutlineItem::toPage('Section 6', $pages[5]),
            OutlineItem::toPage('Section 7', $pages[6]),
            OutlineItem::toPage('Section 8', $pages[7]),
            OutlineItem::toPage('Section 9', $pages[8])
        );

        $result = $document->insertOutlineTableOfContentsBefore(
            $pages[0],
            TableOfContentsPagePlan::withRegions(
                FlowRegion::of(50, 780, 220, 60.0),
                FlowRegion::of(50, 780, 220, 60.0)
            )
        );
        $output = $document->output();

        self::assertSame(3, $result->pagesInserted());
        self::assertSame($document->pages()[0], $result->firstTocPage());
        self::assertSame($document->pages()[2], $result->lastTocPage());
        self::assertStringContainsString('(4) Tj', $output);
        self::assertStringContainsString('(12) Tj', $output);
        self::assertStringNotContainsString('(1) Tj', $output);
        self::assertStringNotContainsString('(2) Tj', $output);
        self::assertStringNotContainsString('(3) Tj', $output);
    }

    public function testInsertOutlineTableOfContentsBeforeSupportsNestedOutlinesDottedLeadersAndUrls(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $secondPage = $document->addPage();
        $anchor = $secondPage->addAnchor(700.0);
        $document->addOutline(
            OutlineItem::toPage('Introduction', $firstPage)->withChildren(
                OutlineItem::toAnchor('Background', $anchor),
                OutlineItem::toUrl('Website', 'https://example.com')
            )
        );

        $result = $document->insertOutlineTableOfContentsBefore(
            $firstPage,
            TableOfContentsPagePlan::withRegions(
                FlowRegion::of(50, 780, 220, 200.0),
                FlowRegion::of(50, 780, 220, 200.0)
            ),
            TableOfContentsOptions::default()->withDottedLeaders()
        );
        $output = $document->output();

        self::assertSame(1, $result->pagesInserted());
        self::assertSame(2, $this->leaderCount($output));
        self::assertStringContainsString('(Website) Tj', $output);
        self::assertSame(1, substr_count($output, '(2) Tj'));
        self::assertSame(1, substr_count($output, '(3) Tj'));
    }

    public function testInsertOutlineTableOfContentsBeforeReturnsTypedNoOpWhenNoOutlinesExist(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $result = $document->insertOutlineTableOfContentsBefore(
            $page,
            TableOfContentsPagePlan::withRegions(
                FlowRegion::of(50, 780, 220, 200.0),
                FlowRegion::of(50, 780, 220, 200.0)
            )
        );

        self::assertTrue($result->isEmpty());
        self::assertSame(0, $result->pagesInserted());
        self::assertNull($result->firstTocPage());
        self::assertNull($result->lastTocPage());
        self::assertNull($result->finalY());
        self::assertSame([$page], $document->pages());
    }

    public function testInsertOutlineTableOfContentsBeforeOutputIsDeterministicForIdenticalInput(): void
    {
        $first = $this->documentWithInsertedToc();
        $second = $this->documentWithInsertedToc();

        self::assertSame($first->output(), $second->output());
    }

    public function testInsertOutlineTableOfContentsBeforeAppliesCurrentDefaultPageTemplateToInsertedPages(): void
    {
        $document = new Document();
        $contentPage = $document->addPage();
        $document->addOutline(OutlineItem::toPage('Introduction', $contentPage));
        $document->setDefaultPageTemplate(new class () implements PageTemplate {
            public function apply(Page $page): void
            {
                $page->drawText('Inserted TOC header', 50, 806);
            }
        });

        $result = $document->insertOutlineTableOfContentsBefore(
            $contentPage,
            TableOfContentsPagePlan::withRegions(
                FlowRegion::of(50, 780, 220, 200.0),
                FlowRegion::of(50, 780, 220, 200.0)
            )
        );
        $output = $document->output();

        self::assertSame(1, $result->pagesInserted());
        self::assertSame(1, substr_count($output, '(Inserted TOC header) Tj'));
    }

    public function testInsertOutlineTableOfContentsBeforeRejectsForeignReferencePagesClearly(): void
    {
        $document = new Document();
        $foreignPage = (new Document())->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided table of contents reference page does not belong to this document.');

        $document->insertOutlineTableOfContentsBefore(
            $foreignPage,
            TableOfContentsPagePlan::withRegions(
                FlowRegion::of(50, 780, 220, 200.0),
                FlowRegion::of(50, 780, 220, 200.0)
            )
        );
    }

    public function testInsertOutlineTableOfContentsBeforeRejectsNoEntryFitsClearly(): void
    {
        $document = new Document();
        $page = $document->addPage();
        $document->addOutline(OutlineItem::toPage('Only entry', $page));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The table of contents region cannot fit even a single entry with the current options.');

        $document->insertOutlineTableOfContentsBefore(
            $page,
            TableOfContentsPagePlan::withRegions(
                FlowRegion::of(50, 780, 220, 20.0),
                FlowRegion::of(50, 780, 220, 20.0)
            )
        );
    }

    private function documentWithInsertedToc(): Document
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $secondPage = $document->addPage();
        $anchor = $secondPage->addAnchor(700.0);
        $document->addOutline(
            OutlineItem::toPage('Introduction', $firstPage)->withChildren(
                OutlineItem::toAnchor('Background', $anchor),
                OutlineItem::toUrl('Website', 'https://example.com')
            )
        );
        $document->insertOutlineTableOfContentsBefore(
            $firstPage,
            TableOfContentsPagePlan::withRegions(
                FlowRegion::of(50, 780, 220, 200.0),
                FlowRegion::of(50, 780, 220, 200.0)
            ),
            TableOfContentsOptions::default()->withDottedLeaders()
        );

        return $document;
    }

    private function leaderCount(string $output): int
    {
        preg_match_all('/\(\.{2,}\) Tj|<([0-9A-F]{4})\1+> Tj/', $output, $matches);

        return count($matches[0]);
    }
}
