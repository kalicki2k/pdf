<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\LinkRect;
use Kalle\Pdf\LinkTarget;
use PHPUnit\Framework\TestCase;

final class PageDuplicationDocumentOutputTest extends TestCase
{
    public function testOutputSupportsDuplicatingContentPagesWithCopiedLinksAndAssets(): void
    {
        $document = (new Document())
            ->setTitle('Page duplication demo')
            ->setAuthor('kalle/pdf tests');

        $sourcePage = $document->addPage();
        $targetPage = $document->addPage();
        $sourcePage->drawText('Catalog page', 50, 780);
        $sourcePage->drawImage($this->jpegFixturePath(), 50, 620, 120, 60);
        $sourcePage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::pageAt($targetPage, 720.0));
        $targetPage->drawText('Details', 50, 720);

        $duplicatePage = $document->duplicatePageAfter($sourcePage);
        $duplicatePage->drawText('Duplicate copy', 50, 760);
        $output = $document->output();

        self::assertSame([$sourcePage, $duplicatePage, $targetPage], $document->pages());
        self::assertSame($output, $document->output());
        self::assertStringContainsString('/Title (Page duplication demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString('/Count 3', $output);
        self::assertSame(2, substr_count($output, '(Catalog page) Tj'));
        self::assertSame(1, substr_count($output, '(Duplicate copy) Tj'));
        self::assertSame(1, substr_count($output, '/Subtype /Image'));
        self::assertSame(2, substr_count($output, '/Im1 Do'));
        self::assertSame(2, substr_count($output, '/Subtype /Link'));
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 720\]/', $output);
        self::assertStringEndsWith('%%EOF', $output);
    }

    public function testOutputSupportsReorderingAndDeletingADuplicatedPageAfterCreation(): void
    {
        $document = new Document();
        $sourcePage = $document->addPage();
        $middlePage = $document->addPage();
        $sourcePage->drawText('Reusable page', 50, 780);
        $middlePage->drawText('Middle page', 50, 780);

        $duplicatePage = $document->duplicatePageAfter($sourcePage);
        $document->movePageAfter($duplicatePage, $middlePage);
        $document->removePage($duplicatePage);
        $output = $document->output();

        self::assertSame([$sourcePage, $middlePage], $document->pages());
        self::assertSame(1, substr_count($output, '(Reusable page) Tj'));
        self::assertSame(1, substr_count($output, '(Middle page) Tj'));
        self::assertStringContainsString('/Count 2', $output);
    }

    private function jpegFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/images/sample.jpg';
    }
}
