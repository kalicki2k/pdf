<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\PageNumberOptions;
use Kalle\Pdf\PageNumberRegion;
use Kalle\Pdf\PdfImportPlacement;
use Kalle\Pdf\PdfPageSelection;
use Kalle\Pdf\TextAlignment;
use PHPUnit\Framework\TestCase;

final class PdfAppendDocumentOutputTest extends TestCase
{
    public function testOutputSupportsAppendingExternalPdfAndStampingAdditionalContent(): void
    {
        $document = (new Document())
            ->setTitle('External import demo')
            ->setAuthor('kalle/pdf tests');
        $cover = $document->addPage();
        $cover->drawText('Cover', 50, 780);

        $result = $document->appendPdf($this->fixturePath('text-document.pdf'));
        $document->numberPages(PageNumberRegion::of(500, 20, 60, TextAlignment::Right), PageNumberOptions::startingAt(1));
        $result->firstAppendedPage()?->drawText('Stamped import', 50, 60);

        $output = $document->output();

        self::assertSame(2, $result->pagesAppended());
        self::assertStringContainsString('/Title (External import demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString('(Cover) Tj', $output);
        self::assertStringContainsString('(Hello World) Tj', $output);
        self::assertStringContainsString('(Second page) Tj', $output);
        self::assertStringContainsString('(Stamped import) Tj', $output);
        self::assertGreaterThanOrEqual(2, substr_count($output, '/Subtype /Form'));
        self::assertStringEndsWith('%%EOF', $output);
    }

    public function testImportedPagesRemainMutableForReorderAndDeletionWorkflows(): void
    {
        $document = new Document();
        $intro = $document->addPage();
        $intro->drawText('Intro', 50, 780);

        $result = $document->appendPdf($this->fixturePath('vector-document.pdf'));
        $firstImportedPage = $result->firstAppendedPage();
        $lastImportedPage = $result->lastAppendedPage();

        self::assertNotNull($firstImportedPage);
        self::assertNotNull($lastImportedPage);

        $document->movePageBefore($lastImportedPage, $intro);
        $document->removePage($firstImportedPage);

        $output = $document->output();

        self::assertSame([$lastImportedPage, $intro], $document->pages());
        self::assertStringContainsString('(Second page) Tj', $output);
        self::assertStringNotContainsString('(Vector demo) Tj', $output);
        self::assertSame(1, substr_count($output, '(Intro) Tj'));
    }

    public function testOutputSupportsSelectedPdfImportBeforeExistingContentAndLaterMutation(): void
    {
        $document = new Document();
        $cover = $document->addPage();
        $cover->drawText('Cover', 50, 780);
        $chapter = $document->addPage();
        $chapter->drawText('Chapter', 50, 780);

        $result = $document->importPdf(
            $this->fixturePath('text-document.pdf'),
            PdfPageSelection::pages(1, 2),
            PdfImportPlacement::before($chapter)
        );
        $firstImportedPage = $result->firstAppendedPage();
        $lastImportedPage = $result->lastAppendedPage();

        self::assertNotNull($firstImportedPage);
        self::assertNotNull($lastImportedPage);

        $lastImportedPage->drawText('Stamped import', 50, 60);
        $document->movePageAfter($lastImportedPage, $chapter);
        $document->removePage($firstImportedPage);

        $output = $document->output();

        self::assertSame([$cover, $chapter, $lastImportedPage], $document->pages());
        self::assertStringContainsString('(Cover) Tj', $output);
        self::assertStringContainsString('(Chapter) Tj', $output);
        self::assertStringContainsString('(Second page) Tj', $output);
        self::assertStringContainsString('(Stamped import) Tj', $output);
        self::assertStringNotContainsString('(Hello World) Tj', $output);
    }

    private function fixturePath(string $filename): string
    {
        return __DIR__ . '/../Fixtures/' . $filename;
    }
}
