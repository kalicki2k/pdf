<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\OutlineItem;
use Kalle\Pdf\PageNumberOptions;
use Kalle\Pdf\PageNumberRegion;
use Kalle\Pdf\TableOfContentsOptions;
use Kalle\Pdf\TextAlignment;
use LogicException;
use PHPUnit\Framework\TestCase;

final class PageOrderingDocumentOutputTest extends TestCase
{
    public function testOutputSupportsMovingLateRenderedTocPagesToTheFront(): void
    {
        $document = (new Document())
            ->setTitle('Page ordering demo')
            ->setAuthor('kalle/pdf tests');

        $chapterOne = $document->addPage();
        $chapterOne->drawText('Chapter 1', 50, 780);
        $chapterOne->drawText('Introduction', 50, 740);

        $chapterTwo = $document->addPage();
        $chapterTwoAnchor = $chapterTwo->addAnchor(700.0);
        $chapterTwo->drawText('Chapter 2', 50, 780);
        $chapterTwo->drawText('Background', 50, 700);

        $appendix = $document->addPage();
        $appendix->drawText('Appendix', 50, 780);

        $document->addOutline(
            OutlineItem::toPage('Chapter 1', $chapterOne)->withChildren(
                OutlineItem::toPageAt('Introduction', $chapterOne, 740.0),
                OutlineItem::toAnchor('Background', $chapterTwoAnchor)
            ),
            OutlineItem::toPage('Appendix', $appendix)
        );
        $document->numberPages(
            PageNumberRegion::of(40, 30, 120, TextAlignment::Center),
            PageNumberOptions::startingAt(1)->withPrefix('No. ')
        );

        $firstTocPage = $document->addPage();
        $secondTocPage = $document->addPage();

        $firstResult = $document->drawOutlineTableOfContents(
            $firstTocPage,
            FlowRegion::of(50, 780, 240, 75.0),
            TableOfContentsOptions::default()
                ->withTitle('Table of Contents')
                ->withDottedLeaders()
        );
        $document->continueOutlineTableOfContents(
            $firstResult->continuation() ?? throw new LogicException('Expected TOC continuation.'),
            $secondTocPage,
            FlowRegion::of(50, 780, 240, 120.0)
        );

        $document->movePageBefore($firstTocPage, $chapterOne);
        $document->movePageBefore($secondTocPage, $chapterOne);
        $output = $document->output();

        self::assertSame([$firstTocPage, $secondTocPage, $chapterOne, $chapterTwo, $appendix], $document->pages());
        self::assertSame($output, $document->output());
        self::assertStringContainsString('/Title (Page ordering demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString('/Count 5', $output);
        self::assertStringContainsString('(Table of Contents) Tj', $output);
        self::assertStringContainsString('(Chapter 1) Tj', $output);
        self::assertStringContainsString('(Introduction) Tj', $output);
        self::assertStringContainsString('(Background) Tj', $output);
        self::assertStringContainsString('(Appendix) Tj', $output);
        self::assertStringContainsString('(No. 1) Tj', $output);
        self::assertStringContainsString('(No. 2) Tj', $output);
        self::assertStringContainsString('(No. 3) Tj', $output);
        self::assertStringNotContainsString('(No. 4) Tj', $output);
        self::assertStringNotContainsString('(No. 5) Tj', $output);
        self::assertSame(2, substr_count($output, '(1) Tj'));
        self::assertSame(1, substr_count($output, '(2) Tj'));
        self::assertSame(1, substr_count($output, '(3) Tj'));
        self::assertGreaterThanOrEqual(4, substr_count($output, '/Subtype /Link'));
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 841\.89\]/', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 740\]/', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 700\]/', $output);
        self::assertStringEndsWith('%%EOF', $output);
    }
}
