<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\OutlineItem;
use Kalle\Pdf\TableOfContentsOptions;
use LogicException;
use PHPUnit\Framework\TestCase;

final class TableOfContentsDocumentOutputTest extends TestCase
{
    public function testOutputSupportsRenderedVisibleTableOfContentsAcrossMultiplePages(): void
    {
        $document = (new Document())
            ->setTitle('Visible TOC demo')
            ->setAuthor('kalle/pdf tests');

        $firstContentPage = $document->addPage();
        $secondContentPage = $document->addPage();
        $thirdContentPage = $document->addPage();
        $firstTocPage = $document->addPage();
        $secondTocPage = $document->addPage();
        $anchor = $secondContentPage->addAnchor(700.0);

        $document->addOutline(
            OutlineItem::toPage('Introduction', $firstContentPage)->withChildren(
                OutlineItem::toAnchor('Background', $anchor),
                OutlineItem::toPageAt('Results', $thirdContentPage, 720.0),
                OutlineItem::toUrl('Website', 'https://example.com')
            ),
            OutlineItem::toPage('Appendix', $thirdContentPage)
        );

        $firstResult = $document->drawOutlineTableOfContents(
            $firstTocPage,
            FlowRegion::of(50, 780, 240, 75.0),
            TableOfContentsOptions::default()->withDottedLeaders()
        );
        $secondResult = $document->continueOutlineTableOfContents(
            $firstResult->continuation() ?? throw new LogicException('Expected TOC continuation.'),
            $secondTocPage,
            FlowRegion::of(50, 780, 240, 120.0)
        );

        $output = $document->output();

        self::assertFalse($firstResult->isComplete());
        self::assertTrue($secondResult->isComplete());
        self::assertSame($output, $document->output());
        self::assertStringContainsString('/Title (Visible TOC demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString('(Contents) Tj', $output);
        self::assertStringContainsString('(Introduction) Tj', $output);
        self::assertStringContainsString('(Background) Tj', $output);
        self::assertStringContainsString('(Results) Tj', $output);
        self::assertStringContainsString('(Website) Tj', $output);
        self::assertStringContainsString('(Appendix) Tj', $output);
        self::assertMatchesRegularExpression('/\(\.+\) Tj/', $output);
        self::assertGreaterThanOrEqual(5, substr_count($output, '/Subtype /Link'));
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 841\.89\]/', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 700\]/', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 720\]/', $output);
        self::assertStringContainsString('/A << /S /URI /URI (https://example.com) >>', $output);
        self::assertStringEndsWith('%%EOF', $output);
    }
}
