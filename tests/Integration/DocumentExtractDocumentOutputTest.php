<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\DocumentPageSelection;
use Kalle\Pdf\LinkRect;
use Kalle\Pdf\LinkTarget;
use PHPUnit\Framework\TestCase;

final class DocumentExtractDocumentOutputTest extends TestCase
{
    public function testOutputSupportsExtractingSelectedPagesAndStampingExtractedDocumentAfterward(): void
    {
        $source = (new Document())
            ->setTitle('Source document')
            ->setAuthor('kalle/pdf tests');
        $firstSourcePage = $source->addPage();
        $secondSourcePage = $source->addPage();
        $thirdSourcePage = $source->addPage();
        $anchor = $thirdSourcePage->addAnchor(700.0);
        $firstSourcePage->drawText('Source first', 50, 780);
        $firstSourcePage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::page($secondSourcePage));
        $secondSourcePage->drawText('Source second', 50, 780);
        $secondSourcePage->addLink(LinkRect::of(50, 680, 120, 16), LinkTarget::anchor($anchor));
        $thirdSourcePage->drawText('Source third', 50, 780);

        $sourceOutputBefore = $source->output();
        $extracted = $source->extractPages(DocumentPageSelection::pages(2, 3));
        $extracted->setTitle('Extracted document');
        $extracted->pages()[1]->drawText('Stamped extract', 50, 60);

        $sourceOutputAfter = $source->output();
        $extractedOutput = $extracted->output();

        self::assertSame($sourceOutputBefore, $sourceOutputAfter);
        self::assertStringContainsString('/Title (Extracted document)', $extractedOutput);
        self::assertStringNotContainsString('/Title (Source document)', $extractedOutput);
        self::assertStringContainsString('(Source second) Tj', $extractedOutput);
        self::assertStringContainsString('(Source third) Tj', $extractedOutput);
        self::assertStringContainsString('(Stamped extract) Tj', $extractedOutput);
        self::assertStringNotContainsString('(Source first) Tj', $extractedOutput);
        self::assertSame(1, substr_count($extractedOutput, '/Subtype /Link'));
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 700\]/', $extractedOutput);
        self::assertStringEndsWith('%%EOF', $extractedOutput);
    }
}
