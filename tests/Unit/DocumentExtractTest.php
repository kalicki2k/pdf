<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\DocumentPageSelection;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\LinkRect;
use Kalle\Pdf\LinkTarget;
use Kalle\Pdf\PageSize;
use PHPUnit\Framework\TestCase;

final class DocumentExtractTest extends TestCase
{
    public function testExtractPagesCanExtractAllPagesIntoNewDocument(): void
    {
        $source = $this->sourceDocumentWithLabels('First extracted', 'Second extracted');

        $extracted = $source->extractPages(DocumentPageSelection::all());

        self::assertNotSame($source, $extracted);
        self::assertSame(2, $extracted->pageCount());
        self::assertStringContainsString('(First extracted) Tj', $extracted->output());
        self::assertStringContainsString('(Second extracted) Tj', $extracted->output());
    }

    public function testExtractPagesCanExtractContiguousPageRange(): void
    {
        $source = $this->sourceDocumentWithLabels('Range first', 'Range second', 'Range third');

        $extracted = $source->extractPages(DocumentPageSelection::between(2, 3));
        $output = $extracted->output();

        self::assertSame(2, $extracted->pageCount());
        self::assertStringNotContainsString('(Range first) Tj', $output);
        self::assertStringContainsString('(Range second) Tj', $output);
        self::assertStringContainsString('(Range third) Tj', $output);
    }

    public function testExtractPagesCanExtractExplicitOrderedPageList(): void
    {
        $source = new Document();
        $source->addPage()->drawText('First source page', 50, 780);
        $source->addPage(new PageSize(320.0, 480.0))->drawText('Second source page', 40, 440);
        $source->addPage(new PageSize(400.0, 640.0))->drawText('Third source page', 50, 600);

        $extracted = $source->extractPages(DocumentPageSelection::pages(3, 1));
        $pages = $extracted->pages();
        $output = $extracted->output();

        self::assertSame(2, $extracted->pageCount());
        self::assertSame(400.0, $pages[0]->size()->width());
        self::assertSame(640.0, $pages[0]->size()->height());
        self::assertSame(595.28, $pages[1]->size()->width());
        self::assertStringContainsString('(Third source page) Tj', $output);
        self::assertStringContainsString('(First source page) Tj', $output);
        self::assertStringNotContainsString('(Second source page) Tj', $output);
    }

    public function testExtractedPagesPreservePageSizeAndContent(): void
    {
        $source = new Document();
        $page = $source->addPage(new PageSize(320.0, 480.0));
        $page->drawText('Sized content', 40, 440);

        $extracted = $source->extractPages(DocumentPageSelection::all());
        $extractedPage = $extracted->pages()[0];

        self::assertSame(320.0, $extractedPage->size()->width());
        self::assertSame(480.0, $extractedPage->size()->height());
        self::assertStringContainsString('(Sized content) Tj', $extracted->output());
    }

    public function testExtractedDocumentDoesNotCopyDocumentLevelMetadataAutomatically(): void
    {
        $source = (new Document())
            ->setTitle('Source title')
            ->setAuthor('Source author');
        $source->addPage()->drawText('Body', 50, 780);

        $extracted = $source->extractPages(DocumentPageSelection::all());
        $output = $extracted->output();

        self::assertStringNotContainsString('/Title (Source title)', $output);
        self::assertStringNotContainsString('/Author (Source author)', $output);
        self::assertStringContainsString('(Body) Tj', $output);
    }

    public function testExtractedDocumentRemainsIndependentFromSourceAfterExtraction(): void
    {
        $source = $this->sourceDocumentWithLabels('Alpha', 'Beta');
        $sourceOutputBefore = $source->output();

        $extracted = $source->extractPages(DocumentPageSelection::pages(1));
        $extracted->pages()[0]->drawText('Stamped extract', 50, 60);

        self::assertSame($sourceOutputBefore, $source->output());
        self::assertStringContainsString('(Stamped extract) Tj', $extracted->output());
        self::assertStringNotContainsString('(Stamped extract) Tj', $source->output());
    }

    public function testExtractedPagesCanBeReorderedAndDeletedAfterward(): void
    {
        $source = $this->sourceDocumentWithLabels('First import', 'Second import');

        $extracted = $source->extractPages(DocumentPageSelection::all());
        $firstPage = $extracted->pages()[0];
        $lastPage = $extracted->pages()[1];

        $extracted->movePageBefore($lastPage, $firstPage);
        $extracted->removePage($firstPage);

        self::assertSame([$lastPage], $extracted->pages());
    }

    public function testExtractPagesPreservesUrlLinks(): void
    {
        $source = new Document();
        $sourcePage = $source->addPage();
        $sourcePage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::url('https://example.com'));

        $extracted = $source->extractPages(DocumentPageSelection::all());
        $extractedPage = $extracted->pages()[0];

        self::assertTrue($extractedPage->links()[0]['target']->isUrl());
        self::assertSame('https://example.com', $extractedPage->links()[0]['target']->urlValue());
    }

    public function testExtractPagesRemapsInternalPageAndAnchorLinksWhenTargetsAreIncluded(): void
    {
        $source = new Document();
        $firstSourcePage = $source->addPage();
        $secondSourcePage = $source->addPage();
        $thirdSourcePage = $source->addPage();
        $anchor = $thirdSourcePage->addAnchor(620.0);
        $firstSourcePage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::page($secondSourcePage));
        $firstSourcePage->addLink(LinkRect::of(50, 680, 120, 16), LinkTarget::pageAt($thirdSourcePage, 700.0));
        $secondSourcePage->addLink(LinkRect::of(50, 660, 120, 16), LinkTarget::anchor($anchor));

        $extracted = $source->extractPages(DocumentPageSelection::pages(1, 2, 3));
        $firstExtractedPage = $extracted->pages()[0];
        $secondExtractedPage = $extracted->pages()[1];
        $thirdExtractedPage = $extracted->pages()[2];

        self::assertSame($secondExtractedPage, $firstExtractedPage->links()[0]['target']->pageTarget());
        self::assertNull($firstExtractedPage->links()[0]['target']->pageY());
        self::assertSame($thirdExtractedPage, $firstExtractedPage->links()[1]['target']->pageTarget());
        self::assertSame(700.0, $firstExtractedPage->links()[1]['target']->pageY());
        self::assertSame($thirdExtractedPage, $secondExtractedPage->links()[0]['target']->pageTarget());
        self::assertSame(620.0, $secondExtractedPage->links()[0]['target']->pageY());
    }

    public function testExtractPagesRejectsPageLinkTargetsOutsideSelectedSet(): void
    {
        $source = new Document();
        $firstSourcePage = $source->addPage();
        $secondSourcePage = $source->addPage();
        $firstSourcePage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::page($secondSourcePage));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(
            'The source document contains a page link target outside the selected import set.'
        );

        $source->extractPages(DocumentPageSelection::pages(1));
    }

    public function testExtractPagesRejectsAnchorTargetsOutsideSelectedSet(): void
    {
        $source = new Document();
        $firstSourcePage = $source->addPage();
        $secondSourcePage = $source->addPage();
        $anchor = $secondSourcePage->addAnchor(620.0);
        $firstSourcePage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::anchor($anchor));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(
            'The source document contains an anchor link target outside the selected import set.'
        );

        $source->extractPages(DocumentPageSelection::pages(1));
    }

    public function testExtractPagesRejectsSelectionThatMatchesNoPagesClearly(): void
    {
        $source = new Document();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(
            'The provided document page selection does not match any existing pages in the source document.'
        );

        $source->extractPages(DocumentPageSelection::all());
    }

    public function testExtractPagesOutputIsDeterministicForIdenticalInput(): void
    {
        $first = $this->sourceDocumentWithLinks()->extractPages(DocumentPageSelection::pages(1, 2, 3));
        $second = $this->sourceDocumentWithLinks()->extractPages(DocumentPageSelection::pages(1, 2, 3));

        self::assertSame($first->output(), $second->output());
    }

    public function testSourceDocumentRemainsUnchangedAfterExtraction(): void
    {
        $source = $this->sourceDocumentWithLabels('Source one', 'Source two');
        $sourceOutputBefore = $source->output();

        $source->extractPages(DocumentPageSelection::pages(2));

        self::assertSame($sourceOutputBefore, $source->output());
        self::assertSame(2, $source->pageCount());
    }

    private function sourceDocumentWithLabels(string ...$labels): Document
    {
        $document = new Document();

        foreach ($labels as $label) {
            $document->addPage()->drawText($label, 50, 780);
        }

        return $document;
    }

    private function sourceDocumentWithLinks(): Document
    {
        $source = new Document();
        $firstPage = $source->addPage();
        $secondPage = $source->addPage();
        $thirdPage = $source->addPage();
        $anchor = $thirdPage->addAnchor(700.0);
        $firstPage->drawText('Source page', 50, 780);
        $firstPage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::page($secondPage));
        $firstPage->addLink(LinkRect::of(50, 680, 120, 16), LinkTarget::pageAt($thirdPage, 690.0));
        $secondPage->addLink(LinkRect::of(50, 660, 120, 16), LinkTarget::anchor($anchor));

        return $source;
    }
}
