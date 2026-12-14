<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\InvalidDocumentException;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\LinkRect;
use Kalle\Pdf\LinkTarget;
use Kalle\Pdf\OutlineItem;
use Kalle\Pdf\TableOfContentsPagePlan;
use Kalle\Pdf\TextFlowPlan;
use LogicException;
use PHPUnit\Framework\TestCase;

final class PageDeletionTest extends TestCase
{
    public function testRemoveFirstPagePreservesSurvivingOrderAndContent(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $middlePage = $document->addPage();
        $lastPage = $document->addPage();
        $firstPage->drawText('First page', 50, 780);
        $middlePage->drawText('Middle page', 50, 780);
        $lastPage->drawText('Last page', 50, 780);

        $document->removePage($firstPage);
        $output = $document->output();

        self::assertSame([$middlePage, $lastPage], $document->pages());
        self::assertStringNotContainsString('(First page) Tj', $output);
        self::assertStringContainsString('(Middle page) Tj', $output);
        self::assertStringContainsString('(Last page) Tj', $output);
    }

    public function testRemoveMiddlePagePreservesSurvivingOrder(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $middlePage = $document->addPage();
        $lastPage = $document->addPage();

        $document->removePage($middlePage);

        self::assertSame([$firstPage, $lastPage], $document->pages());
    }

    public function testRemoveLastPagePreservesRemainingPages(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $secondPage = $document->addPage();
        $lastPage = $document->addPage();

        $document->removePage($lastPage);

        self::assertSame([$firstPage, $secondPage], $document->pages());
    }

    public function testRemoveOnlyPageAllowsDocumentToBecomeEmptyButOutputStillRejects(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $document->removePage($page);

        self::assertSame(0, $document->pageCount());

        $this->expectException(InvalidDocumentException::class);
        $this->expectExceptionMessage('A document must contain at least one page before output can be generated.');

        $document->output();
    }

    public function testRemoveOnlyPageAllowsDocumentToBecomeEmptyButSaveStillRejects(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $document->removePage($page);

        self::assertSame(0, $document->pageCount());

        $this->expectException(InvalidDocumentException::class);
        $this->expectExceptionMessage('A document must contain at least one page before output can be generated.');

        $document->save(sys_get_temp_dir() . '/kalle-pdf-empty-after-delete.pdf');
    }

    public function testRemoveFlowCreatedContinuationPage(): void
    {
        $document = new Document();
        $startPage = $document->addPage();
        $result = $document->flowTextBlock(
            'Alpha Beta Gamma Alpha Beta Gamma',
            $startPage,
            TextFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 45, 28.8),
                continuation: FlowRegion::of(50, 780, 45, 28.8)
            )
        );

        self::assertSame(3, $result->pagesUsed());

        $document->removePage($result->lastPage());

        self::assertSame(2, $document->pageCount());
        self::assertSame([$startPage, $document->pages()[1]], $document->pages());
    }

    public function testRemoveInsertedTableOfContentsPageWhenItIsUnreferencedBySurvivors(): void
    {
        $document = new Document();
        $contentPage = $document->addPage();
        $document->addOutline(OutlineItem::toPage('Introduction', $contentPage));

        $result = $document->insertOutlineTableOfContentsBefore(
            $contentPage,
            TableOfContentsPagePlan::withRegions(
                FlowRegion::of(50, 780, 220, 200.0),
                FlowRegion::of(50, 780, 220, 200.0)
            )
        );
        $tocPage = $result->firstTocPage();

        self::assertSame(1, $result->pagesInserted());

        $document->removePage($tocPage ?? throw new LogicException('Expected a TOC page.'));

        self::assertSame([$contentPage], $document->pages());
    }

    public function testRemovePageAllowsReorderingRemainingPagesAfterDeletion(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $middlePage = $document->addPage();
        $lastPage = $document->addPage();

        $document->removePage($middlePage)->movePageBefore($lastPage, $firstPage);

        self::assertSame([$lastPage, $firstPage], $document->pages());
    }

    public function testRemovePageRejectsForeignPageClearly(): void
    {
        $document = new Document();
        $foreignPage = (new Document())->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided page does not belong to this document.');

        $document->removePage($foreignPage);
    }

    public function testRemovePageRejectsDoubleRemovalClearly(): void
    {
        $document = new Document();
        $page = $document->addPage();
        $document->removePage($page);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided page does not belong to this document.');

        $document->removePage($page);
    }

    public function testRemovedPageCannotBeReusedInDocumentStructureApis(): void
    {
        $document = new Document();
        $document->addPage();
        $removedPage = $document->addPage();
        $document->removePage($removedPage);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided reference page does not belong to this document.');

        $document->insertPageBefore($removedPage);
    }

    public function testDetachedPagesAreRejectedByInsertPageAfter(): void
    {
        $document = new Document();
        $document->addPage();
        $removedPage = $document->addPage();
        $document->removePage($removedPage);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided reference page does not belong to this document.');

        $document->insertPageAfter($removedPage);
    }

    public function testDetachedPagesAreRejectedByMovePageBefore(): void
    {
        $document = new Document();
        $remainingPage = $document->addPage();
        $removedPage = $document->addPage();
        $document->removePage($removedPage);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided page does not belong to this document.');

        $document->movePageBefore($removedPage, $remainingPage);
    }

    public function testDetachedPagesAreRejectedByMovePageAfter(): void
    {
        $document = new Document();
        $remainingPage = $document->addPage();
        $removedPage = $document->addPage();
        $document->removePage($removedPage);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided page does not belong to this document.');

        $document->movePageAfter($removedPage, $remainingPage);
    }

    public function testDetachedPagesRejectAddingLinksAsNavigationMutations(): void
    {
        $document = new Document();
        $targetPage = $document->addPage();
        $removedPage = $document->addPage();
        $document->removePage($removedPage);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(
            'Links can only be added to a page that currently belongs to this document.'
        );

        $removedPage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::page($targetPage));
    }

    public function testDetachedPagesRejectAddingAnchorsAsNavigationMutations(): void
    {
        $document = new Document();
        $document->addPage();
        $removedPage = $document->addPage();
        $document->removePage($removedPage);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(
            'Anchors can only be created on a page that currently belongs to this document.'
        );

        $removedPage->addAnchor(700.0);
    }

    public function testRemovingPageDoesNotFailForOutgoingLinksOnTheRemovedPage(): void
    {
        $document = new Document();
        $linkedPage = $document->addPage();
        $removedPage = $document->addPage();
        $removedPage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::page($linkedPage));

        $document->removePage($removedPage);

        self::assertSame([$linkedPage], $document->pages());
    }

    public function testRemovingPageDoesNotFailForAnchorsOnTheRemovedPageWhenNothingSurvivesThatTargetsThem(): void
    {
        $document = new Document();
        $remainingPage = $document->addPage();
        $removedPage = $document->addPage();
        $removedPage->addAnchor(700.0);
        $removedPage->addAnchor(640.0);

        $document->removePage($removedPage);

        self::assertSame([$remainingPage], $document->pages());
    }

    public function testLivePagesRejectDetachedPageTargetsInLinks(): void
    {
        $document = new Document();
        $livePage = $document->addPage();
        $detachedPage = $document->addPage();
        $document->removePage($detachedPage);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided link target page does not belong to this document.');

        $livePage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::page($detachedPage));
    }

    public function testLivePagesRejectDetachedAnchorTargetsInLinks(): void
    {
        $document = new Document();
        $livePage = $document->addPage();
        $anchorPage = $document->addPage();
        $anchor = $anchorPage->addAnchor(700.0);
        $document->removePage($anchorPage);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided link target anchor does not belong to this document.');

        $livePage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::anchor($anchor));
    }

    public function testRemovePageRejectsSurvivingPageLinksToTheRemovedPage(): void
    {
        $document = new Document();
        $linkPage = $document->addPage();
        $targetPage = $document->addPage();
        $linkPage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::page($targetPage));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Cannot remove a page that is still targeted by a surviving link.');

        $document->removePage($targetPage);
    }

    public function testRemovePageRejectsSurvivingPageLinksToAnchorsOnTheRemovedPage(): void
    {
        $document = new Document();
        $linkPage = $document->addPage();
        $targetPage = $document->addPage();
        $anchor = $targetPage->addAnchor(700.0);
        $linkPage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::anchor($anchor));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(
            'Cannot remove a page that still contains an anchor targeted by a surviving link.'
        );

        $document->removePage($targetPage);
    }

    public function testRemovePageRejectsOutlinesTargetingTheRemovedPage(): void
    {
        $document = new Document();
        $document->addPage();
        $targetPage = $document->addPage();
        $document->addOutline(OutlineItem::toPage('Target', $targetPage));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Cannot remove a page that is still targeted by a surviving outline item.');

        $document->removePage($targetPage);
    }

    public function testRemovePageRejectsOutlinesTargetingAnchorsOnTheRemovedPage(): void
    {
        $document = new Document();
        $document->addPage();
        $targetPage = $document->addPage();
        $anchor = $targetPage->addAnchor(680.0);
        $document->addOutline(OutlineItem::toAnchor('Target section', $anchor));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(
            'Cannot remove a page that still contains an anchor targeted by a surviving outline item.'
        );

        $document->removePage($targetPage);
    }

    public function testDocumentOutlinesRejectDetachedPageTargetsClearly(): void
    {
        $document = new Document();
        $document->addPage();
        $detachedPage = $document->addPage();
        $document->removePage($detachedPage);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided start page does not belong to this document.');

        $document->addOutline(OutlineItem::toPage('Detached', $detachedPage));
    }

    public function testDocumentOutlinesRejectDetachedAnchorTargetsClearly(): void
    {
        $document = new Document();
        $document->addPage();
        $anchorPage = $document->addPage();
        $anchor = $anchorPage->addAnchor(680.0);
        $document->removePage($anchorPage);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided outline target anchor does not belong to this document.');

        $document->addOutline(OutlineItem::toAnchor('Detached anchor', $anchor));
    }

    public function testDeletingAPageAfterPriorReorderingPreservesCurrentSurvivingOrder(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $secondPage = $document->addPage();
        $thirdPage = $document->addPage();
        $fourthPage = $document->addPage();

        $document->movePageBefore($fourthPage, $secondPage);
        $document->removePage($secondPage);

        self::assertSame([$firstPage, $fourthPage, $thirdPage], $document->pages());
    }
}
