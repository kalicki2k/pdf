<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\ContentFlowPlan;
use Kalle\Pdf\ContentSequence;
use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\OutlineItem;
use Kalle\Pdf\Page;
use Kalle\Pdf\PageNumberRegion;
use Kalle\Pdf\PageTemplate;
use Kalle\Pdf\TableOfContentsOptions;
use Kalle\Pdf\TextAlignment;
use Kalle\Pdf\TextContentBlock;
use Kalle\Pdf\TextOptions;
use LogicException;
use PHPUnit\Framework\TestCase;

final class TableOfContentsTest extends TestCase
{
    public function testDrawOutlineTableOfContentsRendersFlatOutlineWithClickableEntriesAndPageNumbers(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $secondPage = $document->addPage();
        $tocPage = $document->addPage();
        $anchor = $secondPage->addAnchor(700.0);

        $document->addOutline(
            OutlineItem::toPage('Introduction', $firstPage),
            OutlineItem::toAnchor('Results', $anchor),
            OutlineItem::toUrl('Website', 'https://example.com')
        );

        $result = $document->drawOutlineTableOfContents($tocPage, FlowRegion::of(50, 780, 220, 200.0));
        $output = $document->output();

        self::assertSame(3, $result->entryCount());
        self::assertTrue($result->titleRendered());
        self::assertTrue($result->isComplete());
        self::assertStringContainsString('(Contents) Tj', $output);
        self::assertStringContainsString('(Introduction) Tj', $output);
        self::assertStringContainsString('(Results) Tj', $output);
        self::assertStringContainsString('(Website) Tj', $output);
        self::assertStringContainsString('(1) Tj', $output);
        self::assertStringContainsString('(2) Tj', $output);
        self::assertSame(0, $this->leaderCount($output));
        self::assertSame(3, substr_count($output, '/Subtype /Link'));
        self::assertStringContainsString('/A << /S /URI /URI (https://example.com) >>', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 841\.89\]/', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 700\]/', $output);
    }

    public function testDrawOutlineTableOfContentsCanRenderDottedLeadersForInternalEntries(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $secondPage = $document->addPage();
        $tocPage = $document->addPage();
        $anchor = $secondPage->addAnchor(700.0);

        $document->addOutline(
            OutlineItem::toPage('Introduction', $firstPage),
            OutlineItem::toAnchor('Results', $anchor),
            OutlineItem::toUrl('Website', 'https://example.com')
        );

        $document->drawOutlineTableOfContents(
            $tocPage,
            FlowRegion::of(50, 780, 220, 200.0),
            TableOfContentsOptions::default()->withDottedLeaders()
        );
        $output = $document->output();

        self::assertSame(2, $this->leaderCount($output));
        self::assertStringContainsString('(1) Tj', $output);
        self::assertStringContainsString('(2) Tj', $output);
    }

    public function testDrawOutlineTableOfContentsRendersNestedIndentationDeterministically(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $secondPage = $document->addPage();
        $tocPage = $document->addPage();

        $document->addOutline(
            OutlineItem::toPage('Introduction', $firstPage)->withChildren(
                OutlineItem::toPage('Background', $secondPage)->withChildren(
                    OutlineItem::toUrl('Website', 'https://example.com/docs')
                )
            )
        );

        $document->drawOutlineTableOfContents($tocPage, FlowRegion::of(50, 780, 220, 200.0));
        $output = $document->output();

        self::assertMatchesRegularExpression('/50(?:\\.0+)? [0-9.]+ Td\\n\\(Introduction\\) Tj/', $output);
        self::assertMatchesRegularExpression('/66(?:\\.0+)? [0-9.]+ Td\\n\\(Background\\) Tj/', $output);
        self::assertMatchesRegularExpression('/82(?:\\.0+)? [0-9.]+ Td\\n\\(Website\\) Tj/', $output);
    }

    public function testDrawOutlineTableOfContentsKeepsIndentedNestedEntriesWhenLeadersAreEnabled(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $secondPage = $document->addPage();
        $thirdPage = $document->addPage();
        $tocPage = $document->addPage();

        $document->addOutline(
            OutlineItem::toPage('Introduction', $firstPage)->withChildren(
                OutlineItem::toPage('Background', $secondPage)->withChildren(
                    OutlineItem::toPage('Details', $thirdPage)
                )
            )
        );

        $document->drawOutlineTableOfContents(
            $tocPage,
            FlowRegion::of(50, 780, 220, 200.0),
            TableOfContentsOptions::default()->withDottedLeaders()
        );
        $output = $document->output();

        self::assertMatchesRegularExpression('/50(?:\\.0+)? [0-9.]+ Td\\n\\(Introduction\\) Tj/', $output);
        self::assertMatchesRegularExpression('/66(?:\\.0+)? [0-9.]+ Td\\n\\(Background\\) Tj/', $output);
        self::assertMatchesRegularExpression('/82(?:\\.0+)? [0-9.]+ Td\\n\\(Details\\) Tj/', $output);
        self::assertSame(3, $this->leaderCount($output));
    }

    public function testDrawOutlineTableOfContentsOmitsPageNumbersForUrlEntries(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $tocPage = $document->addPage();

        $document->addOutline(
            OutlineItem::toPage('Introduction', $firstPage),
            OutlineItem::toUrl('Website', 'https://example.com')
        );

        $document->drawOutlineTableOfContents(
            $tocPage,
            FlowRegion::of(50, 780, 220, 200.0),
            TableOfContentsOptions::default()->withDottedLeaders()
        );
        $output = $document->output();

        self::assertSame(1, substr_count($output, '(1) Tj'));
        self::assertStringContainsString('(Website) Tj', $output);
        self::assertSame(1, $this->leaderCount($output));
    }

    public function testDrawOutlineTableOfContentsSupportsFragmentContinuationAcrossExplicitPages(): void
    {
        $document = new Document();
        $contentPage = $document->addPage();
        $firstTocPage = $document->addPage();
        $secondTocPage = $document->addPage();

        $document->addOutline(
            OutlineItem::toPage('One', $contentPage),
            OutlineItem::toPage('Two', $contentPage),
            OutlineItem::toPage('Three', $contentPage),
            OutlineItem::toPage('Four', $contentPage),
            OutlineItem::toPage('Five', $contentPage),
            OutlineItem::toPage('Six', $contentPage)
        );

        $firstResult = $document->drawOutlineTableOfContents($firstTocPage, FlowRegion::of(50, 780, 220, 70.0));
        $secondResult = $document->continueOutlineTableOfContents(
            $firstResult->continuation() ?? throw new LogicException('Expected TOC continuation.'),
            $secondTocPage,
            FlowRegion::of(50, 780, 220, 80.0)
        );
        $output = $document->output();

        self::assertSame(2, $firstResult->entryCount());
        self::assertTrue($firstResult->titleRendered());
        self::assertTrue($firstResult->hasContinuation());
        self::assertSame(4, $secondResult->entryCount());
        self::assertTrue($secondResult->isComplete());
        self::assertSame(6, substr_count($output, '/Subtype /Link'));
        self::assertStringContainsString('(Six) Tj', $output);
    }

    public function testDrawOutlineTableOfContentsSupportsDottedLeaderContinuationAcrossExplicitPages(): void
    {
        $document = new Document();
        $contentPage = $document->addPage();
        $firstTocPage = $document->addPage();
        $secondTocPage = $document->addPage();

        $document->addOutline(
            OutlineItem::toPage('One', $contentPage),
            OutlineItem::toPage('Two', $contentPage),
            OutlineItem::toPage('Three', $contentPage),
            OutlineItem::toPage('Four', $contentPage),
            OutlineItem::toPage('Five', $contentPage),
            OutlineItem::toPage('Six', $contentPage)
        );

        $firstResult = $document->drawOutlineTableOfContents(
            $firstTocPage,
            FlowRegion::of(50, 780, 220, 70.0),
            TableOfContentsOptions::default()->withDottedLeaders()
        );
        $secondResult = $document->continueOutlineTableOfContents(
            $firstResult->continuation() ?? throw new LogicException('Expected TOC continuation.'),
            $secondTocPage,
            FlowRegion::of(50, 780, 220, 80.0)
        );
        $output = $document->output();

        self::assertFalse($firstResult->isComplete());
        self::assertTrue($secondResult->isComplete());
        self::assertSame(6, $this->leaderCount($output));
    }

    public function testDrawOutlineTableOfContentsSupportsDottedLeadersWithEmbeddedFonts(): void
    {
        $document = new Document();
        $font = $document->registerFont($this->ttfFixturePath());
        $contentPage = $document->addPage();
        $tocPage = $document->addPage();

        $document->addOutline(
            OutlineItem::toPage('Überblick', $contentPage),
            OutlineItem::toPage('Résumé', $contentPage)
        );

        $document->drawOutlineTableOfContents(
            $tocPage,
            FlowRegion::of(50, 780, 240, 200.0),
            TableOfContentsOptions::default()
                ->withDottedLeaders()
                ->withTextOptions(TextOptions::withFont($font))
        );
        $output = $document->output();

        self::assertSame(2, $this->leaderCount($output));
        self::assertStringContainsString('/ToUnicode', $output);
    }

    public function testDrawOutlineTableOfContentsOmitsLeadersGracefullyWhenTheGapIsTooSmall(): void
    {
        $document = new Document();
        $contentPage = $document->addPage();
        $tocPage = $document->addPage();
        $document->addOutline(OutlineItem::toPage('Supercalifragilisticexpialidocious', $contentPage));

        $document->drawOutlineTableOfContents(
            $tocPage,
            FlowRegion::of(50, 780, 90, 200.0),
            TableOfContentsOptions::default()
                ->withDottedLeaders()
                ->withEntryFontSize(18.0)
        );
        $output = $document->output();

        self::assertStringContainsString('(1) Tj', $output);
        self::assertSame(0, $this->leaderCount($output));
    }

    public function testDrawOutlineTableOfContentsRejectsForeignPagesClearly(): void
    {
        $document = new Document();
        $contentPage = $document->addPage();
        $document->addOutline(OutlineItem::toPage('Intro', $contentPage));
        $foreignPage = (new Document())->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided table of contents page does not belong to this document.');

        $document->drawOutlineTableOfContents($foreignPage, FlowRegion::of(50, 780, 220, 200.0));
    }

    public function testContinueOutlineTableOfContentsRejectsForeignContinuationClearly(): void
    {
        $document = new Document();
        $contentPage = $document->addPage();
        $tocPage = $document->addPage();
        $document->addOutline(
            OutlineItem::toPage('One', $contentPage),
            OutlineItem::toPage('Two', $contentPage),
            OutlineItem::toPage('Three', $contentPage)
        );

        $result = $document->drawOutlineTableOfContents($tocPage, FlowRegion::of(50, 780, 220, 60.0));
        $foreignDocument = new Document();
        $foreignPage = $foreignDocument->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided table of contents continuation belongs to a different document.');

        $foreignDocument->continueOutlineTableOfContents(
            $result->continuation() ?? throw new LogicException('Expected TOC continuation.'),
            $foreignPage,
            FlowRegion::of(50, 780, 220, 80.0)
        );
    }

    public function testDrawOutlineTableOfContentsRejectsNoEntryFitsClearly(): void
    {
        $document = new Document();
        $contentPage = $document->addPage();
        $tocPage = $document->addPage();
        $document->addOutline(OutlineItem::toPage('Only entry', $contentPage));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The table of contents region cannot fit even a single entry with the current options.');

        $document->drawOutlineTableOfContents($tocPage, FlowRegion::of(50, 780, 220, 20.0));
    }

    public function testDrawOutlineTableOfContentsRejectsFontsFromOtherDocumentsClearly(): void
    {
        $document = new Document();
        $contentPage = $document->addPage();
        $tocPage = $document->addPage();
        $document->addOutline(OutlineItem::toPage('Only entry', $contentPage));

        $foreignDocument = new Document();
        $foreignFont = $foreignDocument->registerFont($this->ttfFixturePath());

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided font was registered on a different document.');

        $document->drawOutlineTableOfContents(
            $tocPage,
            FlowRegion::of(50, 780, 220, 200.0),
            TableOfContentsOptions::default()->withTextOptions(TextOptions::withFont($foreignFont))
        );
    }

    public function testTableOfContentsOutputIsDeterministicForIdenticalInput(): void
    {
        $first = $this->documentWithRenderedToc();
        $second = $this->documentWithRenderedToc();

        self::assertSame($first->output(), $second->output());
    }

    public function testTableOfContentsLeaderOutputIsDeterministicForIdenticalInput(): void
    {
        $first = $this->documentWithRenderedToc(true);
        $second = $this->documentWithRenderedToc(true);

        self::assertSame($first->output(), $second->output());
    }

    public function testTableOfContentsCoexistsWithTemplatesPageNumbersAndMixedContentFlow(): void
    {
        $document = (new Document())->setDefaultPageTemplate(new class () implements PageTemplate {
            public function apply(Page $page): void
            {
                $page->drawText('Header', 50, 806);
            }
        });

        $contentStartPage = $document->addPage();
        $flowResult = $document->flowContent(
            ContentSequence::of(
                TextContentBlock::of('Alpha Beta Gamma Delta Alpha Beta Gamma Delta')
            ),
            $contentStartPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 60, 28.8),
                continuation: FlowRegion::of(50, 780, 60, 28.8)
            )
        );
        $anchor = $flowResult->lastPage()->addAnchor(760.0);
        $document->addOutline(
            OutlineItem::toPage('Overview', $contentStartPage)->withChildren(
                OutlineItem::toAnchor('Continuation', $anchor)
            )
        );
        $document->numberPages(PageNumberRegion::of(40, 30, 120, TextAlignment::Center));

        $tocPage = $document->addPage();
        $result = $document->drawOutlineTableOfContents($tocPage, FlowRegion::of(50, 780, 220, 200.0));
        $output = $document->output();

        self::assertSame(2, $result->entryCount());
        self::assertSame(4, substr_count($output, '(Header) Tj'));
        self::assertStringContainsString('(1) Tj', $output);
        self::assertStringContainsString('(2) Tj', $output);
        self::assertStringContainsString('(3) Tj', $output);
        self::assertStringContainsString('/Outlines', $output);
        self::assertSame(2, substr_count($output, '/Subtype /Link'));
    }

    private function documentWithRenderedToc(bool $withLeaders = false): Document
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $secondPage = $document->addPage();
        $tocPage = $document->addPage();
        $anchor = $secondPage->addAnchor(700.0);

        $document->addOutline(
            OutlineItem::toPage('Introduction', $firstPage)->withChildren(
                OutlineItem::toAnchor('Results', $anchor),
                OutlineItem::toUrl('Website', 'https://example.com')
            )
        );
        $options = $withLeaders
            ? TableOfContentsOptions::default()->withDottedLeaders()
            : TableOfContentsOptions::default();
        $document->drawOutlineTableOfContents($tocPage, FlowRegion::of(50, 780, 220, 200.0), $options);

        return $document;
    }

    private function leaderCount(string $output): int
    {
        preg_match_all('/\(\.{2,}\) Tj|<([0-9A-F]{4})\1+> Tj/', $output, $matches);

        return count($matches[0]);
    }

    private function ttfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';
    }
}
