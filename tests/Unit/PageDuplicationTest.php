<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\LineStyle;
use Kalle\Pdf\LinkRect;
use Kalle\Pdf\LinkTarget;
use Kalle\Pdf\Page;
use Kalle\Pdf\PageSize;
use Kalle\Pdf\PageTemplate;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

final class PageDuplicationTest extends TestCase
{
    public function testDuplicatePageAfterCreatesDistinctPageWithCopiedTextAndPageSize(): void
    {
        $document = new Document();
        $beforePage = $document->addPage();
        $sourcePage = $document->addPage(new PageSize(300.0, 500.0));
        $afterPage = $document->addPage();
        $sourcePage->drawText('Duplicated text', 50, 460);

        $duplicatePage = $document->duplicatePageAfter($sourcePage);
        $output = $document->output();

        self::assertNotSame($sourcePage, $duplicatePage);
        self::assertSame([$beforePage, $sourcePage, $duplicatePage, $afterPage], $document->pages());
        self::assertSame(300.0, $duplicatePage->size()->width());
        self::assertSame(500.0, $duplicatePage->size()->height());
        self::assertSame(2, substr_count($output, '(Duplicated text) Tj'));
    }

    public function testDuplicatePageAfterCopiesPageLocalLinksWithoutRemappingTargets(): void
    {
        $document = new Document();
        $sourcePage = $document->addPage();
        $targetPage = $document->addPage();
        $sourcePage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::page($sourcePage));
        $sourcePage->addLink(LinkRect::of(50, 680, 120, 16), LinkTarget::pageAt($targetPage, 650.0));

        $duplicatePage = $document->duplicatePageAfter($sourcePage);

        self::assertCount(2, $duplicatePage->links());
        self::assertSame($sourcePage, $duplicatePage->links()[0]['target']->pageTarget());
        self::assertSame($targetPage, $duplicatePage->links()[1]['target']->pageTarget());
        self::assertSame(650.0, $duplicatePage->links()[1]['target']->pageY());
        self::assertSame($sourcePage->links()[0]['rect'], $duplicatePage->links()[0]['rect']);
    }

    public function testDuplicatePageAfterCopiesTextShapesAndImages(): void
    {
        $document = new Document();
        $sourcePage = $document->addPage();
        $sourcePage->drawText('Catalog sheet', 50, 780);
        $sourcePage->drawLine(50, 760, 170, 760, 1.5, LineStyle::withColor(Color::rgb(0, 0, 255)));
        $sourcePage->drawRect(
            50,
            700,
            120,
            40,
            1.0,
            RectangleStyle::strokeAndFill(Color::rgb(255, 240, 210), Color::rgb(200, 0, 0))
        );
        $sourcePage->drawImage($this->jpegFixturePath(), 50, 620, 120, 60);

        $document->duplicatePageAfter($sourcePage);
        $output = $document->output();

        self::assertSame(2, substr_count($output, '(Catalog sheet) Tj'));
        self::assertSame(2, substr_count($output, "q\n1.5 w\n0 0 1 RG\n50 760 m\n170 760 l\nS\nQ"));
        self::assertSame(2, substr_count($output, "q\n1 w\n0.78 0 0 RG\n1 0.94 0.82 rg\n50 700 120 40 re\nB\nQ"));
        self::assertSame(1, substr_count($output, '/Subtype /Image'));
        self::assertSame(2, substr_count($output, '/Im1 Do'));
    }

    public function testDuplicatePageAfterDoesNotApplyDefaultPageTemplateASecondTime(): void
    {
        $document = (new Document())->setDefaultPageTemplate(new class () implements PageTemplate {
            public function apply(Page $page): void
            {
                $page->drawText('Template Header', 50, 810);
            }
        });

        $sourcePage = $document->addPage();
        $document->duplicatePageAfter($sourcePage);
        $output = $document->output();

        self::assertSame(2, substr_count($output, '(Template Header) Tj'));
    }

    public function testDuplicatePageAfterReusesDocumentBoundImageAndFontAssets(): void
    {
        $document = new Document();
        $font = $document->registerFont($this->ttfFixturePath());
        $sourcePage = $document->addPage();
        $sourcePage->drawText('Łódź', 50, 780, 12.0, TextOptions::withFont($font));
        $sourcePage->drawImage($this->jpegFixturePath(), 50, 620, 120, 60);

        $document->duplicatePageAfter($sourcePage);
        $output = $document->output();

        self::assertSame(1, substr_count($output, '/Subtype /Type0'));
        self::assertSame(1, substr_count($output, '/FontFile2'));
        self::assertSame(1, substr_count($output, '/Subtype /Image'));
        self::assertSame(2, preg_match_all('/<[0-9A-F]+> Tj/', $output));
        self::assertSame(2, substr_count($output, '/Im1 Do'));
    }

    public function testDuplicatePageAfterCanCloneImportedPdfPagesAsNormalPages(): void
    {
        $document = new Document();
        $document->appendPdf($this->pdfFixturePath());
        $sourcePage = $document->pages()[0];

        $duplicatePage = $document->duplicatePageAfter($sourcePage);
        $output = $document->output();

        self::assertNotSame($sourcePage, $duplicatePage);
        self::assertSame([$sourcePage, $duplicatePage, $document->pages()[2]], $document->pages());
        self::assertSame(2, substr_count($output, '/XP1 Do'));
    }

    public function testDuplicatedPageCanBeReorderedAndDeletedAfterward(): void
    {
        $document = new Document();
        $sourcePage = $document->addPage();
        $targetPage = $document->addPage();
        $sourcePage->drawText('Original', 50, 780);
        $duplicatePage = $document->duplicatePageAfter($sourcePage);

        $document->movePageAfter($duplicatePage, $targetPage)->removePage($duplicatePage);
        $output = $document->output();

        self::assertSame([$sourcePage, $targetPage], $document->pages());
        self::assertSame(1, substr_count($output, '(Original) Tj'));
    }

    public function testDuplicatePageAfterRejectsForeignPagesClearly(): void
    {
        $document = new Document();
        $foreignPage = (new Document())->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided source page does not belong to this document.');

        $document->duplicatePageAfter($foreignPage);
    }

    public function testDuplicatePageAfterRejectsDetachedPagesClearly(): void
    {
        $document = new Document();
        $sourcePage = $document->addPage();
        $document->removePage($sourcePage);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided source page does not belong to this document.');

        $document->duplicatePageAfter($sourcePage);
    }

    public function testDuplicatePageAfterOutputIsDeterministicForIdenticalInput(): void
    {
        $first = $this->duplicatedDocument();
        $second = $this->duplicatedDocument();

        self::assertSame($first->output(), $second->output());
    }

    private function duplicatedDocument(): Document
    {
        $document = new Document();
        $sourcePage = $document->addPage();
        $targetPage = $document->addPage();
        $sourcePage->drawText('Deterministic page', 50, 780);
        $sourcePage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::pageAt($targetPage, 720.0));
        $document->duplicatePageAfter($sourcePage);

        return $document;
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
