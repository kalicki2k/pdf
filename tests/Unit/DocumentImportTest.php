<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\DocumentAppendResult;
use Kalle\Pdf\DocumentImportPlacement;
use Kalle\Pdf\DocumentPageSelection;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\LinkRect;
use Kalle\Pdf\LinkTarget;
use Kalle\Pdf\Page;
use Kalle\Pdf\PageSize;
use Kalle\Pdf\PageTemplate;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

final class DocumentImportTest extends TestCase
{
    public function testImportDocumentCanImportAllPages(): void
    {
        $target = new Document();
        $existingPage = $target->addPage();
        $source = new Document();
        $firstSourcePage = $source->addPage();
        $secondSourcePage = $source->addPage(new PageSize(320.0, 480.0));
        $firstSourcePage->drawText('First imported', 50, 780);
        $secondSourcePage->drawText('Second imported', 40, 440);

        $result = $target->importDocument($source, DocumentPageSelection::all());

        self::assertInstanceOf(DocumentAppendResult::class, $result);
        self::assertSame(2, $result->pagesAppended());
        self::assertSame([$existingPage, $result->firstAppendedPage(), $result->lastAppendedPage()], $target->pages());
        self::assertStringContainsString('(First imported) Tj', $target->output());
        self::assertStringContainsString('(Second imported) Tj', $target->output());
    }

    public function testImportDocumentCanImportContiguousPageRange(): void
    {
        $target = new Document();
        $source = $this->sourceDocumentWithLabels('Range first', 'Range second', 'Range third');

        $result = $target->importDocument($source, DocumentPageSelection::between(2, 3));
        $output = $target->output();

        self::assertSame(2, $result->pagesAppended());
        self::assertStringNotContainsString('(Range first) Tj', $output);
        self::assertStringContainsString('(Range second) Tj', $output);
        self::assertStringContainsString('(Range third) Tj', $output);
    }

    public function testImportDocumentCanImportExplicitOrderedPageList(): void
    {
        $target = new Document();
        $source = new Document();
        $source->addPage()->drawText('First source page', 50, 780);
        $source->addPage(new PageSize(320.0, 480.0))->drawText('Second source page', 40, 440);
        $source->addPage(new PageSize(400.0, 640.0))->drawText('Third source page', 50, 600);

        $result = $target->importDocument($source, DocumentPageSelection::pages(3, 1));
        $pages = $target->pages();
        $output = $target->output();

        self::assertSame(2, $result->pagesAppended());
        self::assertSame(400.0, $pages[0]->size()->width());
        self::assertSame(640.0, $pages[0]->size()->height());
        self::assertSame(595.28, $pages[1]->size()->width());
        self::assertStringContainsString('(Third source page) Tj', $output);
        self::assertStringContainsString('(First source page) Tj', $output);
        self::assertStringNotContainsString('(Second source page) Tj', $output);
    }

    public function testImportDocumentCanPlaceImportedPagesBeforeTargetPage(): void
    {
        $target = new Document();
        $intro = $target->addPage();
        $chapter = $target->addPage();
        $source = $this->sourceDocumentWithLabels('Imported page');

        $result = $target->importDocument(
            $source,
            DocumentPageSelection::all(),
            DocumentImportPlacement::before($chapter)
        );

        self::assertSame([$intro, $result->firstAppendedPage(), $chapter], $target->pages());
    }

    public function testImportDocumentCanPlaceImportedPagesAfterTargetPage(): void
    {
        $target = new Document();
        $intro = $target->addPage();
        $chapter = $target->addPage();
        $source = $this->sourceDocumentWithLabels('Imported page');

        $result = $target->importDocument(
            $source,
            DocumentPageSelection::all(),
            DocumentImportPlacement::after($intro)
        );

        self::assertSame([$intro, $result->firstAppendedPage(), $chapter], $target->pages());
    }

    public function testImportDocumentPreservesUrlLinksOnImportedPages(): void
    {
        $target = new Document();
        $source = new Document();
        $sourcePage = $source->addPage();
        $sourcePage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::url('https://example.com'));

        $result = $target->importDocument($source, DocumentPageSelection::all());
        $importedPage = $result->firstAppendedPage();

        self::assertNotNull($importedPage);
        self::assertTrue($importedPage->links()[0]['target']->isUrl());
        self::assertSame('https://example.com', $importedPage->links()[0]['target']->urlValue());
    }

    public function testImportDocumentRemapsInternalPageAndAnchorLinksWhenTargetsAreSelected(): void
    {
        $target = new Document();
        $source = new Document();
        $firstSourcePage = $source->addPage();
        $secondSourcePage = $source->addPage();
        $thirdSourcePage = $source->addPage();
        $anchor = $thirdSourcePage->addAnchor(620.0);
        $firstSourcePage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::page($secondSourcePage));
        $firstSourcePage->addLink(LinkRect::of(50, 680, 120, 16), LinkTarget::pageAt($thirdSourcePage, 700.0));
        $secondSourcePage->addLink(LinkRect::of(50, 660, 120, 16), LinkTarget::anchor($anchor));

        $result = $target->importDocument($source, DocumentPageSelection::pages(1, 2, 3));
        $importedFirstPage = $result->firstAppendedPage();
        $importedSecondPage = $target->pages()[1];
        $importedThirdPage = $result->lastAppendedPage();

        self::assertNotNull($importedFirstPage);
        self::assertNotNull($importedThirdPage);
        self::assertSame($importedSecondPage, $importedFirstPage->links()[0]['target']->pageTarget());
        self::assertNull($importedFirstPage->links()[0]['target']->pageY());
        self::assertSame($importedThirdPage, $importedFirstPage->links()[1]['target']->pageTarget());
        self::assertSame(700.0, $importedFirstPage->links()[1]['target']->pageY());
        self::assertSame($importedThirdPage, $importedSecondPage->links()[0]['target']->pageTarget());
        self::assertSame(620.0, $importedSecondPage->links()[0]['target']->pageY());
    }

    public function testImportDocumentRejectsPageLinkTargetsOutsideSelectedImportSet(): void
    {
        $target = new Document();
        $source = new Document();
        $firstSourcePage = $source->addPage();
        $secondSourcePage = $source->addPage();
        $firstSourcePage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::page($secondSourcePage));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(
            'The source document contains a page link target outside the selected import set.'
        );

        $target->importDocument($source, DocumentPageSelection::pages(1));
    }

    public function testImportDocumentRejectsAnchorTargetsOutsideSelectedImportSet(): void
    {
        $target = new Document();
        $source = new Document();
        $firstSourcePage = $source->addPage();
        $secondSourcePage = $source->addPage();
        $anchor = $secondSourcePage->addAnchor(620.0);
        $firstSourcePage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::anchor($anchor));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(
            'The source document contains an anchor link target outside the selected import set.'
        );

        $target->importDocument($source, DocumentPageSelection::pages(1));
    }

    public function testImportDocumentDoesNotApplyDefaultPageTemplateToImportedPages(): void
    {
        $target = (new Document())->setDefaultPageTemplate(new class () implements PageTemplate {
            public function apply(Page $page): void
            {
                $page->drawText('Target header', 50, 810);
            }
        });
        $target->addPage();
        $source = new Document();
        $source->addPage()->drawText('Imported body', 50, 780);

        $target->importDocument($source, DocumentPageSelection::all());
        $output = $target->output();

        self::assertSame(1, substr_count($output, '(Target header) Tj'));
        self::assertSame(1, substr_count($output, '(Imported body) Tj'));
    }

    public function testImportDocumentReusesDocumentBoundImageAndFontAssets(): void
    {
        $target = new Document();
        $source = new Document();
        $font = $source->registerFont($this->ttfFixturePath());
        $firstSourcePage = $source->addPage();
        $secondSourcePage = $source->addPage();
        $firstSourcePage->drawText('Łódź', 50, 780, 12.0, TextOptions::withFont($font));
        $firstSourcePage->drawImage($this->jpegFixturePath(), 50, 620, 120, 60);
        $secondSourcePage->drawText('Žluť', 50, 780, 12.0, TextOptions::withFont($font));
        $secondSourcePage->drawImage($this->jpegFixturePath(), 50, 620, 120, 60);

        $target->importDocument($source, DocumentPageSelection::all());
        $output = $target->output();

        self::assertSame(1, substr_count($output, '/Subtype /Type0'));
        self::assertSame(1, substr_count($output, '/FontFile2'));
        self::assertSame(1, substr_count($output, '/Subtype /Image'));
        self::assertSame(2, substr_count($output, '/Im1 Do'));
    }

    public function testImportedPagesCanBeReorderedAndDeletedAfterImport(): void
    {
        $target = new Document();
        $existingPage = $target->addPage();
        $source = $this->sourceDocumentWithLabels('First import', 'Second import');

        $result = $target->importDocument($source, DocumentPageSelection::all());
        $firstImportedPage = $result->firstAppendedPage();
        $lastImportedPage = $result->lastAppendedPage();

        self::assertNotNull($firstImportedPage);
        self::assertNotNull($lastImportedPage);

        $target->movePageBefore($lastImportedPage, $existingPage);
        $target->removePage($firstImportedPage);

        self::assertSame([$lastImportedPage, $existingPage], $target->pages());
    }

    public function testImportDocumentRejectsSelfImportClearly(): void
    {
        $document = new Document();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('A document cannot be imported into itself.');

        $document->importDocument($document, DocumentPageSelection::all());
    }

    public function testImportDocumentRejectsForeignPlacementReferencePageClearly(): void
    {
        $target = new Document();
        $source = $this->sourceDocumentWithLabels('Imported page');
        $foreignPage = (new Document())->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided document import reference page does not belong to this document.');

        $target->importDocument(
            $source,
            DocumentPageSelection::all(),
            DocumentImportPlacement::before($foreignPage)
        );
    }

    public function testImportDocumentRejectsDetachedPlacementReferencePageClearly(): void
    {
        $target = new Document();
        $source = $this->sourceDocumentWithLabels('Imported page');
        $detachedPage = $target->addPage();
        $target->removePage($detachedPage);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided document import reference page does not belong to this document.');

        $target->importDocument(
            $source,
            DocumentPageSelection::all(),
            DocumentImportPlacement::after($detachedPage)
        );
    }

    public function testDocumentPageSelectionRejectsDuplicateExplicitPagesClearly(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(
            'Document page selection page 1 is duplicated; repeated source pages are not supported in this milestone.'
        );

        DocumentPageSelection::pages(1, 1);
    }

    public function testImportDocumentOutputIsDeterministicForIdenticalInput(): void
    {
        $firstTarget = new Document();
        $firstTarget->addPage();
        $firstTarget->importDocument($this->sourceDocumentWithLinks(), DocumentPageSelection::pages(1, 2, 3));

        $secondTarget = new Document();
        $secondTarget->addPage();
        $secondTarget->importDocument($this->sourceDocumentWithLinks(), DocumentPageSelection::pages(1, 2, 3));

        self::assertSame($firstTarget->output(), $secondTarget->output());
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

    private function jpegFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/images/sample.jpg';
    }

    private function ttfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';
    }
}
