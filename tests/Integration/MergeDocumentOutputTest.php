<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\MergeSource;
use Kalle\Pdf\PdfPageSelection;
use PHPUnit\Framework\TestCase;

final class MergeDocumentOutputTest extends TestCase
{
    public function testOutputSupportsMergingMixedSourcesAndStampingAfterward(): void
    {
        $target = (new Document())
            ->setTitle('Merge demo')
            ->setAuthor('kalle/pdf tests');
        $cover = $target->addPage();
        $cover->drawText('Cover', 50, 780);

        $appendix = new Document();
        $appendix->addPage()->drawText('Appendix section', 50, 780);

        $result = $target->merge(
            MergeSource::document($appendix),
            MergeSource::pdf($this->fixturePath('text-document.pdf'), PdfPageSelection::pages(2))
        );
        $result->lastAppendedPage()?->drawText('Stamped after merge', 50, 60);

        $output = $target->output();

        self::assertSame(2, $result->sourcesMerged());
        self::assertSame(2, $result->pagesAppended());
        self::assertStringContainsString('/Title (Merge demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString('(Cover) Tj', $output);
        self::assertStringContainsString('(Appendix section) Tj', $output);
        self::assertStringContainsString('(Second page) Tj', $output);
        self::assertStringContainsString('(Stamped after merge) Tj', $output);
        self::assertStringNotContainsString('(Hello World) Tj', $output);
        self::assertStringEndsWith('%%EOF', $output);
    }

    public function testMergedPagesRemainMutableForReorderAndDeletionWorkflows(): void
    {
        $target = new Document();
        $intro = $target->addPage();
        $intro->drawText('Intro', 50, 780);

        $appendix = new Document();
        $appendix->addPage()->drawText('Appendix', 50, 780);

        $result = $target->merge(
            MergeSource::document($appendix),
            MergeSource::pdf($this->fixturePath('vector-document.pdf'), PdfPageSelection::pages(2))
        );
        $firstMergedPage = $result->firstAppendedPage();
        $lastMergedPage = $result->lastAppendedPage();

        self::assertNotNull($firstMergedPage);
        self::assertNotNull($lastMergedPage);

        $target->movePageBefore($lastMergedPage, $intro);
        $target->removePage($firstMergedPage);

        $output = $target->output();

        self::assertSame([$lastMergedPage, $intro], $target->pages());
        self::assertStringContainsString('(Second page) Tj', $output);
        self::assertStringContainsString('(Intro) Tj', $output);
        self::assertStringNotContainsString('(Appendix) Tj', $output);
    }

    private function fixturePath(string $filename): string
    {
        return __DIR__ . '/../Fixtures/' . $filename;
    }
}
