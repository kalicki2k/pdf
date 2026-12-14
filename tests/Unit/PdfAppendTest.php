<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\InvalidPdfException;
use Kalle\Pdf\Exception\UnsupportedPdfException;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\LinkRect;
use Kalle\Pdf\LinkTarget;
use Kalle\Pdf\Page;
use Kalle\Pdf\PageTemplate;
use Kalle\Pdf\PdfAppendResult;
use Kalle\Pdf\PdfImportPlacement;
use Kalle\Pdf\PdfPageSelection;
use PHPUnit\Framework\TestCase;

final class PdfAppendTest extends TestCase
{
    public function testAppendPdfAppendsSimpleOnePageFixture(): void
    {
        $target = new Document();
        $existingPage = $target->addPage();
        $sourcePath = $this->temporaryGeneratedPdfPath(static function (Document $document): void {
            $page = $document->addPage();
            $page->drawText('External hello', 50, 780);
        });

        try {
            $result = $target->appendPdf($sourcePath);
            $output = $target->output();

            self::assertInstanceOf(PdfAppendResult::class, $result);
            self::assertFalse($result->isEmpty());
            self::assertSame(1, $result->pagesAppended());
            self::assertSame($result->firstAppendedPage(), $result->lastAppendedPage());
            self::assertSame([$existingPage, $result->firstAppendedPage()], $target->pages());
            self::assertStringContainsString('(External hello) Tj', $output);
        } finally {
            @unlink($sourcePath);
        }
    }

    public function testAppendPdfPreservesImportedPageSizesFromExternalFixture(): void
    {
        $target = new Document();

        $result = $target->appendPdf($this->fixturePath('two-page-document.pdf'));
        $firstImportedPage = $result->firstAppendedPage();
        $lastImportedPage = $result->lastAppendedPage();

        self::assertSame(2, $result->pagesAppended());
        self::assertNotNull($firstImportedPage);
        self::assertNotNull($lastImportedPage);
        self::assertSame(595.28, $firstImportedPage->size()->width());
        self::assertSame(841.89, $firstImportedPage->size()->height());
        self::assertSame(300.0, $lastImportedPage->size()->width());
        self::assertSame(500.0, $lastImportedPage->size()->height());
    }

    public function testImportPdfImportsAllPagesAtEndByDefault(): void
    {
        $target = new Document();
        $existingPage = $target->addPage();

        $result = $target->importPdf($this->fixturePath('text-document.pdf'), PdfPageSelection::all());

        self::assertSame(2, $result->pagesAppended());
        self::assertSame([$existingPage, $result->firstAppendedPage(), $result->lastAppendedPage()], $target->pages());
        self::assertStringContainsString('(Hello World) Tj', $target->output());
        self::assertStringContainsString('(Second page) Tj', $target->output());
    }

    public function testImportPdfCanImportContiguousPageRange(): void
    {
        $sourcePath = $this->temporaryGeneratedPdfPath(static function (Document $document): void {
            $document->addPage()->drawText('Range first', 50, 780);
            $document->addPage()->drawText('Range second', 50, 780);
            $document->addPage()->drawText('Range third', 50, 780);
        });

        try {
            $target = new Document();
            $result = $target->importPdf($sourcePath, PdfPageSelection::between(2, 3));
            $output = $target->output();

            self::assertSame(2, $result->pagesAppended());
            self::assertStringNotContainsString('(Range first) Tj', $output);
            self::assertStringContainsString('(Range second) Tj', $output);
            self::assertStringContainsString('(Range third) Tj', $output);
            self::assertLessThan(
                strpos($output, '(Range third) Tj'),
                strpos($output, '(Range second) Tj')
            );
        } finally {
            @unlink($sourcePath);
        }
    }

    public function testImportPdfCanImportExplicitOrderedPageListIncludingRepeatedPages(): void
    {
        $target = new Document();

        $result = $target->importPdf(
            $this->fixturePath('two-page-document.pdf'),
            PdfPageSelection::pages(2, 1, 2)
        );
        $pages = $target->pages();

        self::assertSame(3, $result->pagesAppended());
        self::assertCount(3, $pages);
        self::assertSame(300.0, $pages[0]->size()->width());
        self::assertSame(500.0, $pages[0]->size()->height());
        self::assertSame(595.28, $pages[1]->size()->width());
        self::assertSame(841.89, $pages[1]->size()->height());
        self::assertSame(300.0, $pages[2]->size()->width());
        self::assertSame(500.0, $pages[2]->size()->height());
        self::assertNotSame($pages[0], $pages[2]);
    }

    public function testImportPdfCanInsertBeforeReferencePage(): void
    {
        $document = new Document();
        $intro = $document->addPage();
        $chapter = $document->addPage();

        $result = $document->importPdf(
            $this->fixturePath('two-page-document.pdf'),
            PdfPageSelection::pages(2),
            PdfImportPlacement::before($chapter)
        );
        $importedPage = $result->firstAppendedPage();

        self::assertNotNull($importedPage);
        self::assertSame([$intro, $importedPage, $chapter], $document->pages());
        self::assertSame(300.0, $importedPage->size()->width());
        self::assertSame(500.0, $importedPage->size()->height());
    }

    public function testImportPdfCanInsertAfterReferencePage(): void
    {
        $document = new Document();
        $intro = $document->addPage();
        $chapter = $document->addPage();

        $result = $document->importPdf(
            $this->fixturePath('two-page-document.pdf'),
            PdfPageSelection::pages(1),
            PdfImportPlacement::after($intro)
        );
        $importedPage = $result->firstAppendedPage();

        self::assertNotNull($importedPage);
        self::assertSame([$intro, $importedPage, $chapter], $document->pages());
        self::assertSame(595.28, $importedPage->size()->width());
        self::assertSame(841.89, $importedPage->size()->height());
    }

    public function testAppendPdfAllowsDrawingOnTopOfImportedPages(): void
    {
        $target = new Document();
        $result = $target->appendPdf($this->fixturePath('text-document.pdf'));
        $importedFirstPage = $result->firstAppendedPage();

        self::assertNotNull($importedFirstPage);
        $importedFirstPage->drawText('Stamped later', 50, 40);

        $output = $target->output();

        self::assertStringContainsString('(Hello World) Tj', $output);
        self::assertStringContainsString('(Stamped later) Tj', $output);
    }

    public function testAppendPdfOmitsSourceInteractiveLinksFromImportedPages(): void
    {
        $sourcePath = $this->temporaryGeneratedPdfPath(static function (Document $document): void {
            $page = $document->addPage();
            $page->drawText('Interactive source', 50, 780);
            $page->addLink(LinkRect::of(50, 760, 120, 16), LinkTarget::url('https://example.com'));
        });

        try {
            $target = new Document();
            $result = $target->appendPdf($sourcePath);
            $importedPage = $result->firstAppendedPage();

            self::assertNotNull($importedPage);
            self::assertSame([], $importedPage->links());
            self::assertSame(0, substr_count($target->output(), '/Subtype /Link'));
        } finally {
            @unlink($sourcePath);
        }
    }

    public function testAppendPdfDoesNotApplyDefaultPageTemplateToImportedPages(): void
    {
        $document = (new Document())->setDefaultPageTemplate(new class () implements PageTemplate {
            public function apply(Page $page): void
            {
                $page->drawText('Template header', 50, 810);
            }
        });

        $document->addPage();
        $document->appendPdf($this->fixturePath('text-document.pdf'));
        $output = $document->output();

        self::assertSame(1, substr_count($output, '(Template header) Tj'));
        self::assertSame(1, substr_count($output, '(Hello World) Tj'));
    }

    public function testImportedPagesCanBeReorderedAndDeletedAfterAppendPdf(): void
    {
        $document = new Document();
        $intro = $document->addPage();
        $intro->drawText('Intro', 50, 780);
        $result = $document->appendPdf($this->fixturePath('text-document.pdf'));
        $firstImportedPage = $result->firstAppendedPage();
        $lastImportedPage = $result->lastAppendedPage();

        self::assertNotNull($firstImportedPage);
        self::assertNotNull($lastImportedPage);

        $document->movePageBefore($lastImportedPage, $intro);
        $document->removePage($firstImportedPage);

        self::assertSame([$lastImportedPage, $intro], $document->pages());
        self::assertStringContainsString('(Second page) Tj', $document->output());
        self::assertStringNotContainsString('(Hello World) Tj', $document->output());
    }

    public function testAppendPdfOutputIsDeterministicForIdenticalInput(): void
    {
        $firstDocument = new Document();
        $firstDocument->appendPdf($this->fixturePath('text-document.pdf'));

        $secondDocument = new Document();
        $secondDocument->appendPdf($this->fixturePath('text-document.pdf'));

        self::assertSame($firstDocument->output(), $secondDocument->output());
    }

    public function testImportPdfOutputIsDeterministicForIdenticalSelectionAndPlacement(): void
    {
        $firstDocument = new Document();
        $firstReferencePage = $firstDocument->addPage();
        $firstDocument->importPdf(
            $this->fixturePath('text-document.pdf'),
            PdfPageSelection::pages(2, 1),
            PdfImportPlacement::after($firstReferencePage)
        );

        $secondDocument = new Document();
        $secondReferencePage = $secondDocument->addPage();
        $secondDocument->importPdf(
            $this->fixturePath('text-document.pdf'),
            PdfPageSelection::pages(2, 1),
            PdfImportPlacement::after($secondReferencePage)
        );

        self::assertSame($firstDocument->output(), $secondDocument->output());
    }

    public function testAppendPdfRejectsInvalidPathClearly(): void
    {
        $document = new Document();

        $this->expectException(InvalidPdfException::class);
        $this->expectExceptionMessage('PDF import path does not point to a readable file');

        $document->appendPdf(__DIR__ . '/../Fixtures/missing.pdf');
    }

    public function testAppendPdfRejectsEncryptedPdfClearly(): void
    {
        $document = new Document();
        $path = $this->temporaryPdfPath('encrypted', $this->buildClassicPdf(
            [
                '<< /Type /Catalog >>',
            ],
            ' /Encrypt 9 0 R'
        ));

        try {
            $this->expectException(UnsupportedPdfException::class);
            $this->expectExceptionMessage('Encrypted PDFs are not supported');

            $document->appendPdf($path);
        } finally {
            @unlink($path);
        }
    }

    public function testAppendPdfRejectsUnsupportedCrossReferenceStreamsClearly(): void
    {
        $document = new Document();
        $path = $this->temporaryPdfPath('xref-stream', "%PDF-1.5\n1 0 obj\n<< /Type /XRef >>\nendobj\nstartxref\n9\n%%EOF");

        try {
            $this->expectException(UnsupportedPdfException::class);
            $this->expectExceptionMessage('Only classic xref-table PDFs are supported');

            $document->appendPdf($path);
        } finally {
            @unlink($path);
        }
    }

    public function testAppendPdfRejectsMalformedPdfClearly(): void
    {
        $document = new Document();
        $path = $this->temporaryPdfPath('malformed', "%PDF-1.4\nbroken");

        try {
            $this->expectException(InvalidPdfException::class);

            $document->appendPdf($path);
        } finally {
            @unlink($path);
        }
    }

    public function testPdfPageSelectionRejectsNonPositivePageNumbersClearly(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('PDF page selection page must be 1 or greater.');

        PdfPageSelection::pages(0);
    }

    public function testImportPdfRejectsOutOfRangeRangeSelectionClearly(): void
    {
        $document = new Document();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided PDF page selection ends at page 3, but the source PDF contains only 2 pages.');

        $document->importPdf($this->fixturePath('two-page-document.pdf'), PdfPageSelection::between(2, 3));
    }

    public function testImportPdfRejectsForeignReferencePageClearly(): void
    {
        $document = new Document();
        $foreignPage = (new Document())->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided PDF import reference page does not belong to this document.');

        $document->importPdf(
            $this->fixturePath('text-document.pdf'),
            PdfPageSelection::pages(1),
            PdfImportPlacement::before($foreignPage)
        );
    }

    public function testImportPdfRejectsDetachedReferencePageClearly(): void
    {
        $document = new Document();
        $detachedPage = $document->addPage();
        $document->removePage($detachedPage);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided PDF import reference page does not belong to this document.');

        $document->importPdf(
            $this->fixturePath('text-document.pdf'),
            PdfPageSelection::pages(1),
            PdfImportPlacement::after($detachedPage)
        );
    }

    private function fixturePath(string $filename): string
    {
        return __DIR__ . '/../Fixtures/' . $filename;
    }

    private function temporaryPdfPath(string $label, string $bytes): string
    {
        $path = sys_get_temp_dir() . '/kalle-pdf-' . $label . '-' . sha1($bytes) . '.pdf';
        file_put_contents($path, $bytes);

        return $path;
    }

    /**
     * @param callable(Document): void $builder
     */
    private function temporaryGeneratedPdfPath(callable $builder): string
    {
        $document = new Document();
        $builder($document);
        $path = sys_get_temp_dir() . '/kalle-pdf-external-source-' . spl_object_id($document) . '.pdf';
        $document->save($path);

        return $path;
    }

    /**
     * @param list<string> $objects
     */
    private function buildClassicPdf(array $objects, string $trailerExtra = ''): string
    {
        $output = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $index => $body) {
            $objectId = $index + 1;
            $offsets[$objectId] = strlen($output);
            $output .= sprintf("%d 0 obj\n%s\nendobj\n", $objectId, $body);
        }

        $xrefOffset = strlen($output);
        $output .= sprintf("xref\n0 %d\n0000000000 65535 f \n", count($objects) + 1);

        foreach ($offsets as $offset) {
            $output .= sprintf("%010d 00000 n \n", $offset);
        }

        $output .= sprintf("trailer\n<< /Size %d /Root 1 0 R%s >>\n", count($objects) + 1, $trailerExtra);
        $output .= "startxref\n";
        $output .= sprintf("%d\n", $xrefOffset);
        $output .= "%%EOF";

        return $output;
    }
}
