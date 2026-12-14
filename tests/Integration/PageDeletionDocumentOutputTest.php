<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\LinkRect;
use Kalle\Pdf\LinkTarget;
use Kalle\Pdf\OutlineItem;
use Kalle\Pdf\TableOfContentsOptions;
use Kalle\Pdf\TableOfContentsPagePlan;
use PHPUnit\Framework\TestCase;

final class PageDeletionDocumentOutputTest extends TestCase
{
    public function testOutputSupportsDeletingAnUnreferencedPageAfterVisibleTocInsertion(): void
    {
        $document = $this->documentWithInsertedTocAndDeletedAppendix();
        $output = $document->output();

        self::assertSame($output, $document->output());
        self::assertStringContainsString('/Title (Page deletion demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString('/Count 3', $output);
        self::assertStringContainsString('(Contents) Tj', $output);
        self::assertStringContainsString('(Chapter 1) Tj', $output);
        self::assertStringContainsString('(Background) Tj', $output);
        self::assertStringContainsString('(Website) Tj', $output);
        self::assertStringNotContainsString('(Appendix) Tj', $output);
        self::assertMatchesRegularExpression('/\(\.+\) Tj/', $output);
        self::assertStringContainsString('(2) Tj', $output);
        self::assertStringContainsString('(3) Tj', $output);
        self::assertGreaterThanOrEqual(3, substr_count($output, '/Subtype /Link'));
        self::assertStringContainsString('/Outlines', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 841\.89\]/', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 700\]/', $output);
        self::assertStringContainsString('/A << /S /URI /URI (https://example.com/docs) >>', $output);
        self::assertStringEndsWith('%%EOF', $output);
    }

    public function testDeletingAStillReferencedPageFailsClearlyInANavigationWorkflow(): void
    {
        $document = new Document();
        $sourcePage = $document->addPage();
        $targetPage = $document->addPage();
        $sourcePage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::pageAt($targetPage, 700.0));
        $document->addOutline(OutlineItem::toPage('Target', $targetPage));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Cannot remove a page that is still targeted by a surviving link.');

        $document->removePage($targetPage);
    }

    public function testPageDeletionWorkflowOutputIsDeterministicForIdenticalInput(): void
    {
        $first = $this->documentWithInsertedTocAndDeletedAppendix();
        $second = $this->documentWithInsertedTocAndDeletedAppendix();

        self::assertSame($first->output(), $second->output());
    }

    private function documentWithInsertedTocAndDeletedAppendix(): Document
    {
        $document = (new Document())
            ->setTitle('Page deletion demo')
            ->setAuthor('kalle/pdf tests');

        $firstContentPage = $document->addPage();
        $firstContentPage->drawText('Chapter 1', 50, 780);

        $secondContentPage = $document->addPage();
        $backgroundAnchor = $secondContentPage->addAnchor(700.0);
        $secondContentPage->drawText('Background', 50, 700);

        $appendixPage = $document->addPage();
        $appendixPage->drawText('Appendix', 50, 780);

        $document->addOutline(
            OutlineItem::toPage('Chapter 1', $firstContentPage)->withChildren(
                OutlineItem::toAnchor('Background', $backgroundAnchor),
                OutlineItem::toUrl('Website', 'https://example.com/docs')
            )
        );
        $document->insertOutlineTableOfContentsBefore(
            $firstContentPage,
            TableOfContentsPagePlan::withRegions(
                FlowRegion::of(50, 780, 240, 90.0),
                FlowRegion::of(50, 780, 240, 120.0)
            ),
            TableOfContentsOptions::default()->withDottedLeaders()
        );
        $document->removePage($appendixPage);

        return $document;
    }
}
