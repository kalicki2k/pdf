<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\LinkRect;
use Kalle\Pdf\LinkTarget;
use Kalle\Pdf\OutlineItem;
use PHPUnit\Framework\TestCase;

final class DocumentAppendDocumentOutputTest extends TestCase
{
    public function testOutputSupportsAppendingAnotherDocumentWithInternalNavigation(): void
    {
        $target = (new Document())
            ->setTitle('Document append demo')
            ->setAuthor('kalle/pdf tests');
        $targetIntro = $target->addPage();
        $targetIntro->drawText('Target intro', 50, 780);
        $target->addOutline(OutlineItem::toPage('Target intro', $targetIntro));

        $source = new Document();
        $sourceFirstPage = $source->addPage();
        $sourceSecondPage = $source->addPage();
        $anchor = $sourceSecondPage->addAnchor(700.0);
        $sourceFirstPage->drawText('Imported chapter', 50, 780);
        $sourceFirstPage->drawImage($this->jpegFixturePath(), 50, 620, 120, 60);
        $sourceFirstPage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::page($sourceSecondPage));
        $sourceFirstPage->addLink(LinkRect::of(50, 680, 120, 16), LinkTarget::anchor($anchor));
        $sourceSecondPage->drawText('Imported details', 50, 700);
        $source->addOutline(OutlineItem::toPage('Imported chapter', $sourceFirstPage));

        $result = $target->appendDocument($source);
        $appendedFirstPage = $result->firstAppendedPage();
        $appendedLastPage = $result->lastAppendedPage();
        $output = $target->output();

        self::assertSame(2, $result->pagesAppended());
        self::assertSame([$targetIntro, $appendedFirstPage, $appendedLastPage], $target->pages());
        self::assertSame($output, $target->output());
        self::assertStringContainsString('/Title (Document append demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString('/Count 3', $output);
        self::assertStringContainsString('(Target intro) Tj', $output);
        self::assertStringContainsString('(Imported chapter) Tj', $output);
        self::assertStringContainsString('(Imported details) Tj', $output);
        self::assertStringContainsString('/Outlines', $output);
        self::assertStringContainsString('/Title (Target intro)', $output);
        self::assertStringNotContainsString('/Title (Imported chapter)', $output);
        self::assertSame(1, substr_count($output, '/Subtype /Image'));
        self::assertSame(1, substr_count($output, '/Im1 Do'));
        self::assertSame(2, substr_count($output, '/Subtype /Link'));
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 841\.89\]/', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 700\]/', $output);
        self::assertStringEndsWith('%%EOF', $output);
    }

    public function testAppendedPagesRemainMutableForReorderAndDeletionWorkflows(): void
    {
        $target = new Document();
        $introPage = $target->addPage();
        $introPage->drawText('Intro', 50, 780);

        $source = new Document();
        $sourcePage = $source->addPage();
        $sourcePage->drawText('Imported', 50, 780);

        $result = $target->appendDocument($source);
        $importedPage = $result->firstAppendedPage();
        $target->movePageBefore($importedPage ?? $introPage, $introPage);
        $target->removePage($importedPage ?? $introPage);

        $output = $target->output();

        self::assertSame([$introPage], $target->pages());
        self::assertSame(1, substr_count($output, '(Intro) Tj'));
        self::assertStringNotContainsString('(Imported) Tj', $output);
    }

    private function jpegFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/images/sample.jpg';
    }
}
