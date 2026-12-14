<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\DocumentAppendResult;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\LinkRect;
use Kalle\Pdf\LinkTarget;
use Kalle\Pdf\OutlineItem;
use Kalle\Pdf\Page;
use Kalle\Pdf\PageSize;
use Kalle\Pdf\PageTemplate;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

final class DocumentAppendTest extends TestCase
{
    public function testAppendDocumentAppendsSimpleOnePageDocument(): void
    {
        $target = new Document();
        $existingPage = $target->addPage();
        $source = new Document();
        $sourcePage = $source->addPage();
        $sourcePage->drawText('Imported page', 50, 780);

        $result = $target->appendDocument($source);
        $output = $target->output();

        self::assertInstanceOf(DocumentAppendResult::class, $result);
        self::assertFalse($result->isEmpty());
        self::assertSame(1, $result->pagesAppended());
        self::assertSame($result->firstAppendedPage(), $result->lastAppendedPage());
        self::assertSame([$existingPage, $result->firstAppendedPage()], $target->pages());
        self::assertStringContainsString('(Imported page) Tj', $output);
    }

    public function testAppendDocumentAppendsMultiPageDocumentWithPreservedSizesAndContent(): void
    {
        $target = new Document();
        $target->addPage();
        $source = new Document();
        $firstSourcePage = $source->addPage();
        $secondSourcePage = $source->addPage(new PageSize(320.0, 480.0));
        $firstSourcePage->drawText('First imported', 50, 780);
        $secondSourcePage->drawText('Second imported', 40, 440);

        $result = $target->appendDocument($source);
        $firstAppendedPage = $result->firstAppendedPage();
        $lastAppendedPage = $result->lastAppendedPage();

        self::assertSame(2, $result->pagesAppended());
        self::assertSame(3, $target->pageCount());
        self::assertNotNull($firstAppendedPage);
        self::assertNotNull($lastAppendedPage);
        self::assertSame(595.28, $firstAppendedPage->size()->width());
        self::assertSame(320.0, $lastAppendedPage->size()->width());
        self::assertSame(480.0, $lastAppendedPage->size()->height());
        self::assertStringContainsString('(First imported) Tj', $target->output());
        self::assertStringContainsString('(Second imported) Tj', $target->output());
    }

    public function testAppendDocumentLeavesSourceDocumentUnchanged(): void
    {
        $target = new Document();
        $target->addPage();
        $source = new Document();
        $firstSourcePage = $source->addPage();
        $secondSourcePage = $source->addPage();
        $firstSourcePage->drawText('Alpha', 50, 780);
        $secondSourcePage->drawText('Beta', 50, 780);
        $sourceOutputBefore = $source->output();

        $target->appendDocument($source);

        self::assertSame([$firstSourcePage, $secondSourcePage], $source->pages());
        self::assertSame($sourceOutputBefore, $source->output());
    }

    public function testAppendDocumentPreservesUrlLinksOnImportedPages(): void
    {
        $target = new Document();
        $target->addPage();
        $source = new Document();
        $sourcePage = $source->addPage();
        $sourcePage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::url('https://example.com'));

        $result = $target->appendDocument($source);
        $importedPage = $result->firstAppendedPage();

        self::assertNotNull($importedPage);
        self::assertTrue($importedPage->links()[0]['target']->isUrl());
        self::assertSame('https://example.com', $importedPage->links()[0]['target']->urlValue());
    }

    public function testAppendDocumentRemapsInternalPageAndAnchorLinksWithinImportedPages(): void
    {
        $target = new Document();
        $target->addPage();
        $source = new Document();
        $firstSourcePage = $source->addPage();
        $secondSourcePage = $source->addPage();
        $thirdSourcePage = $source->addPage();
        $anchor = $thirdSourcePage->addAnchor(620.0);
        $firstSourcePage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::page($secondSourcePage));
        $firstSourcePage->addLink(LinkRect::of(50, 680, 120, 16), LinkTarget::pageAt($thirdSourcePage, 700.0));
        $secondSourcePage->addLink(LinkRect::of(50, 660, 120, 16), LinkTarget::anchor($anchor));

        $result = $target->appendDocument($source);
        $importedFirstPage = $result->firstAppendedPage();
        $importedSecondPage = $target->pages()[2];
        $importedThirdPage = $result->lastAppendedPage();

        self::assertNotNull($importedFirstPage);
        self::assertNotNull($importedThirdPage);
        self::assertSame($importedSecondPage, $importedFirstPage->links()[0]['target']->pageTarget());
        self::assertNull($importedFirstPage->links()[0]['target']->pageY());
        self::assertSame($importedThirdPage, $importedFirstPage->links()[1]['target']->pageTarget());
        self::assertSame(700.0, $importedFirstPage->links()[1]['target']->pageY());
        self::assertSame($importedThirdPage, $importedSecondPage->links()[0]['target']->pageTarget());
        self::assertSame(620.0, $importedSecondPage->links()[0]['target']->pageY());
        self::assertNull($importedSecondPage->links()[0]['target']->anchorTarget());
    }

    public function testAppendDocumentDoesNotApplyDefaultPageTemplateToImportedPages(): void
    {
        $target = (new Document())->setDefaultPageTemplate(new class () implements PageTemplate {
            public function apply(Page $page): void
            {
                $page->drawText('Target header', 50, 810);
            }
        });
        $target->addPage();
        $source = new Document();
        $sourcePage = $source->addPage();
        $sourcePage->drawText('Imported body', 50, 780);

        $target->appendDocument($source);
        $output = $target->output();

        self::assertSame(1, substr_count($output, '(Target header) Tj'));
        self::assertSame(1, substr_count($output, '(Imported body) Tj'));
    }

    public function testAppendDocumentReusesDocumentBoundImageAndFontAssets(): void
    {
        $target = new Document();
        $target->addPage();
        $source = new Document();
        $font = $source->registerFont($this->ttfFixturePath());
        $firstSourcePage = $source->addPage();
        $secondSourcePage = $source->addPage();
        $firstSourcePage->drawText('Łódź', 50, 780, 12.0, TextOptions::withFont($font));
        $firstSourcePage->drawImage($this->jpegFixturePath(), 50, 620, 120, 60);
        $secondSourcePage->drawText('Žluť', 50, 780, 12.0, TextOptions::withFont($font));
        $secondSourcePage->drawImage($this->jpegFixturePath(), 50, 620, 120, 60);

        $target->appendDocument($source);
        $output = $target->output();

        self::assertSame(1, substr_count($output, '/Subtype /Type0'));
        self::assertSame(1, substr_count($output, '/FontFile2'));
        self::assertSame(1, substr_count($output, '/Subtype /Image'));
        self::assertSame(2, substr_count($output, '/Im1 Do'));
    }

    public function testImportedPagesCanBeReorderedAndDeletedAfterAppend(): void
    {
        $target = new Document();
        $existingPage = $target->addPage();
        $source = new Document();
        $firstSourcePage = $source->addPage();
        $secondSourcePage = $source->addPage();

        $result = $target->appendDocument($source);
        $firstImportedPage = $result->firstAppendedPage();
        $lastImportedPage = $result->lastAppendedPage();

        $target->movePageBefore($lastImportedPage ?? $existingPage, $existingPage);
        $target->removePage($firstImportedPage ?? $existingPage);

        self::assertSame([$lastImportedPage, $existingPage], $target->pages());
    }

    public function testAppendDocumentCanImportPagesThatOriginatedFromExternalPdfAppend(): void
    {
        $target = new Document();
        $target->addPage();
        $source = new Document();
        $source->appendPdf($this->pdfFixturePath());

        $result = $target->appendDocument($source);
        $output = $target->output();

        self::assertSame(2, $result->pagesAppended());
        self::assertStringContainsString('(Hello World) Tj', $output);
        self::assertStringContainsString('(Second page) Tj', $output);
    }

    public function testAppendDocumentRejectsSelfAppendClearly(): void
    {
        $document = new Document();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('A document cannot be appended to itself.');

        $document->appendDocument($document);
    }

    public function testAppendDocumentReturnsTypedNoOpForEmptySource(): void
    {
        $target = new Document();
        $page = $target->addPage();
        $source = new Document();

        $result = $target->appendDocument($source);

        self::assertTrue($result->isEmpty());
        self::assertSame(0, $result->pagesAppended());
        self::assertNull($result->firstAppendedPage());
        self::assertNull($result->lastAppendedPage());
        self::assertSame([$page], $target->pages());
    }

    public function testAppendDocumentOutputIsDeterministicForIdenticalInput(): void
    {
        $firstTarget = new Document();
        $firstTarget->addPage();
        $firstTarget->appendDocument($this->sourceDocumentWithInternalLinks());

        $secondTarget = new Document();
        $secondTarget->addPage();
        $secondTarget->appendDocument($this->sourceDocumentWithInternalLinks());

        self::assertSame($firstTarget->output(), $secondTarget->output());
    }

    private function sourceDocumentWithInternalLinks(): Document
    {
        $source = new Document();
        $firstPage = $source->addPage();
        $secondPage = $source->addPage();
        $anchor = $secondPage->addAnchor(700.0);
        $firstPage->drawText('Source page', 50, 780);
        $firstPage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::page($secondPage));
        $firstPage->addLink(LinkRect::of(50, 680, 120, 16), LinkTarget::anchor($anchor));
        $source->addOutline(OutlineItem::toPage('Source section', $firstPage));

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

    private function pdfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/text-document.pdf';
    }
}
