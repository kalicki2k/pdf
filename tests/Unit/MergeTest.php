<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\InvalidPdfException;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\MergeResult;
use Kalle\Pdf\MergeSource;
use Kalle\Pdf\PageSize;
use Kalle\Pdf\PdfPageSelection;
use PHPUnit\Framework\TestCase;

final class MergeTest extends TestCase
{
    public function testMergeCanAppendOneSameLibraryDocument(): void
    {
        $target = new Document();
        $existingPage = $target->addPage();
        $source = new Document();
        $source->addPage()->drawText('Merged appendix', 50, 780);

        $result = $target->merge(MergeSource::document($source));

        self::assertInstanceOf(MergeResult::class, $result);
        self::assertSame(1, $result->sourcesMerged());
        self::assertSame(1, $result->pagesAppended());
        self::assertSame([$existingPage, $result->firstAppendedPage()], $target->pages());
        self::assertStringContainsString('(Merged appendix) Tj', $target->output());
    }

    public function testMergeCanAppendOneExternalPdf(): void
    {
        $target = new Document();

        $result = $target->merge(MergeSource::pdf($this->pdfFixturePath()));

        self::assertSame(1, $result->sourcesMerged());
        self::assertSame(2, $result->pagesAppended());
        self::assertStringContainsString('(Hello World) Tj', $target->output());
        self::assertStringContainsString('(Second page) Tj', $target->output());
    }

    public function testMergeCanAppendMultipleMixedSourcesInCallerOrder(): void
    {
        $target = new Document();
        $intro = $target->addPage();
        $intro->drawText('Intro', 50, 780);

        $appendix = new Document();
        $appendix->addPage()->drawText('Appendix A', 50, 780);

        $sourcePdfPath = $this->temporaryGeneratedPdfPath(static function (Document $document): void {
            $document->addPage()->drawText('Pdf page one', 50, 780);
            $document->addPage(new PageSize(320.0, 480.0))->drawText('Pdf page two', 50, 440);
            $document->addPage()->drawText('Pdf page three', 50, 780);
        });

        try {
            $result = $target->merge(
                MergeSource::document($appendix),
                MergeSource::pdf($sourcePdfPath, PdfPageSelection::pages(3, 1))
            );
            $pages = $target->pages();
            $output = $target->output();

            self::assertSame(2, $result->sourcesMerged());
            self::assertSame(3, $result->pagesAppended());
            self::assertSame([$intro, $pages[1], $pages[2], $pages[3]], $pages);
            self::assertStringContainsString('(Appendix A) Tj', $output);
            self::assertStringContainsString('(Pdf page three) Tj', $output);
            self::assertStringContainsString('(Pdf page one) Tj', $output);
            self::assertSame(595.28, $pages[2]->size()->width());
            self::assertSame(595.28, $pages[3]->size()->width());
            self::assertLessThan(
                strpos($output, '(Pdf page three) Tj'),
                strpos($output, '(Appendix A) Tj')
            );
            self::assertLessThan(
                strpos($output, '(Pdf page one) Tj'),
                strpos($output, '(Pdf page three) Tj')
            );
        } finally {
            @unlink($sourcePdfPath);
        }
    }

    public function testMergeRespectsExternalPdfSelection(): void
    {
        $target = new Document();

        $result = $target->merge(
            MergeSource::pdf($this->twoPagePdfFixturePath(), PdfPageSelection::pages(2))
        );
        $importedPage = $result->firstAppendedPage();

        self::assertSame(1, $result->pagesAppended());
        self::assertNotNull($importedPage);
        self::assertSame(300.0, $importedPage->size()->width());
        self::assertSame(500.0, $importedPage->size()->height());
    }

    public function testMergeCanAppendAfterExistingPages(): void
    {
        $target = new Document();
        $firstExisting = $target->addPage();
        $secondExisting = $target->addPage();
        $source = new Document();
        $source->addPage()->drawText('Tail page', 50, 780);

        $result = $target->merge(MergeSource::document($source));

        self::assertSame([$firstExisting, $secondExisting, $result->firstAppendedPage()], $target->pages());
    }

    public function testMergeRejectsSelfMergeClearly(): void
    {
        $document = new Document();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('A document cannot be merged into itself.');

        $document->merge(MergeSource::document($document));
    }

    public function testMergeRejectsInvalidExternalPdfSourceClearly(): void
    {
        $document = new Document();

        $this->expectException(InvalidPdfException::class);
        $this->expectExceptionMessage('PDF import path does not point to a readable file');

        $document->merge(MergeSource::pdf(__DIR__ . '/../Fixtures/missing.pdf'));
    }

    public function testMergeOutputIsDeterministicForIdenticalInput(): void
    {
        $first = new Document();
        $first->addPage();
        $first->merge(
            MergeSource::document($this->appendixDocument()),
            MergeSource::pdf($this->pdfFixturePath(), PdfPageSelection::pages(2, 1))
        );

        $second = new Document();
        $second->addPage();
        $second->merge(
            MergeSource::document($this->appendixDocument()),
            MergeSource::pdf($this->pdfFixturePath(), PdfPageSelection::pages(2, 1))
        );

        self::assertSame($first->output(), $second->output());
    }

    public function testMergedPagesRemainReorderableAndDeletableAfterward(): void
    {
        $target = new Document();
        $intro = $target->addPage();
        $appendix = $this->appendixDocument();

        $result = $target->merge(
            MergeSource::document($appendix),
            MergeSource::pdf($this->pdfFixturePath(), PdfPageSelection::pages(2))
        );
        $firstMergedPage = $result->firstAppendedPage();
        $lastMergedPage = $result->lastAppendedPage();

        self::assertNotNull($firstMergedPage);
        self::assertNotNull($lastMergedPage);

        $target->movePageBefore($lastMergedPage, $intro);
        $target->removePage($firstMergedPage);

        self::assertSame([$lastMergedPage, $intro], $target->pages());
    }

    private function appendixDocument(): Document
    {
        $document = new Document();
        $document->addPage()->drawText('Appendix page', 50, 780);

        return $document;
    }

    private function pdfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/text-document.pdf';
    }

    private function twoPagePdfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/two-page-document.pdf';
    }

    /**
     * @param callable(Document): void $builder
     */
    private function temporaryGeneratedPdfPath(callable $builder): string
    {
        $document = new Document();
        $builder($document);
        $path = sys_get_temp_dir() . '/kalle-pdf-merge-source-' . spl_object_id($document) . '.pdf';
        $document->save($path);

        return $path;
    }
}
