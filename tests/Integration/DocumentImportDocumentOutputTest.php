<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\DocumentImportPlacement;
use Kalle\Pdf\DocumentPageSelection;
use Kalle\Pdf\LinkRect;
use Kalle\Pdf\LinkTarget;
use PHPUnit\Framework\TestCase;

final class DocumentImportDocumentOutputTest extends TestCase
{
    public function testOutputSupportsImportingSelectedPagesBeforeExistingContentAndStampingAfterward(): void
    {
        $target = (new Document())
            ->setTitle('Document import demo')
            ->setAuthor('kalle/pdf tests');
        $cover = $target->addPage();
        $cover->drawText('Cover', 50, 780);
        $chapter = $target->addPage();
        $chapter->drawText('Chapter', 50, 780);

        $source = new Document();
        $sourceFirstPage = $source->addPage();
        $sourceSecondPage = $source->addPage();
        $sourceThirdPage = $source->addPage();
        $anchor = $sourceThirdPage->addAnchor(700.0);
        $sourceFirstPage->drawText('Imported first', 50, 780);
        $sourceFirstPage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::page($sourceSecondPage));
        $sourceSecondPage->drawText('Imported second', 50, 780);
        $sourceSecondPage->addLink(LinkRect::of(50, 680, 120, 16), LinkTarget::anchor($anchor));
        $sourceThirdPage->drawText('Imported third', 50, 780);

        $result = $target->importDocument(
            $source,
            DocumentPageSelection::pages(2, 3),
            DocumentImportPlacement::before($chapter)
        );
        $firstImportedPage = $result->firstAppendedPage();
        $lastImportedPage = $result->lastAppendedPage();

        self::assertNotNull($firstImportedPage);
        self::assertNotNull($lastImportedPage);

        $lastImportedPage->drawText('Stamped import', 50, 60);

        $output = $target->output();

        self::assertSame([$cover, $firstImportedPage, $lastImportedPage, $chapter], $target->pages());
        self::assertStringContainsString('/Title (Document import demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString('(Cover) Tj', $output);
        self::assertStringContainsString('(Chapter) Tj', $output);
        self::assertStringContainsString('(Imported second) Tj', $output);
        self::assertStringContainsString('(Imported third) Tj', $output);
        self::assertStringContainsString('(Stamped import) Tj', $output);
        self::assertStringNotContainsString('(Imported first) Tj', $output);
        self::assertSame(1, substr_count($output, '/Subtype /Link'));
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 700\]/', $output);
        self::assertStringEndsWith('%%EOF', $output);
    }

    public function testImportedPagesRemainMutableForReorderAndDeletionWorkflows(): void
    {
        $target = new Document();
        $intro = $target->addPage();
        $intro->drawText('Intro', 50, 780);

        $source = new Document();
        $source->addPage()->drawText('Imported first', 50, 780);
        $source->addPage()->drawText('Imported second', 50, 780);

        $result = $target->importDocument($source, DocumentPageSelection::pages(1, 2));
        $firstImportedPage = $result->firstAppendedPage();
        $lastImportedPage = $result->lastAppendedPage();

        self::assertNotNull($firstImportedPage);
        self::assertNotNull($lastImportedPage);

        $target->movePageBefore($lastImportedPage, $intro);
        $target->removePage($firstImportedPage);

        $output = $target->output();

        self::assertSame([$lastImportedPage, $intro], $target->pages());
        self::assertStringContainsString('(Imported second) Tj', $output);
        self::assertStringContainsString('(Intro) Tj', $output);
        self::assertStringNotContainsString('(Imported first) Tj', $output);
    }
}
