<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Color;
use Kalle\Pdf\ContentFlowPlan;
use Kalle\Pdf\ContentSequence;
use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\LinkRect;
use Kalle\Pdf\LinkTarget;
use Kalle\Pdf\OutlineItem;
use Kalle\Pdf\Page;
use Kalle\Pdf\PageNumberRegion;
use Kalle\Pdf\PageTemplate;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\TextAlignment;
use Kalle\Pdf\TextContentBlock;
use PHPUnit\Framework\TestCase;

final class NavigationTest extends TestCase
{
    public function testLinkRectRejectsInvalidWidthClearly(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Link rectangle width must be a positive finite number in PDF points.');

        LinkRect::of(50, 700, 0.0, 16.0);
    }

    public function testLinkTargetRejectsInvalidUrlClearly(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Link URL must be an absolute URI.');

        LinkTarget::url('example.com');
    }

    public function testLinkTargetRejectsInvalidPagePositionClearly(): void
    {
        $page = (new Document())->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Link destination y must be a finite number in PDF points.');

        LinkTarget::pageAt($page, NAN);
    }

    public function testPageAnchorsRejectInvalidYClearly(): void
    {
        $page = (new Document())->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Anchor y must be a finite number in PDF points.');

        $page->addAnchor(INF);
    }

    public function testOutlineItemRejectsEmptyTitlesClearly(): void
    {
        $document = new Document();
        $page = $document->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Outline titles must not be empty.');

        OutlineItem::toPage('', $page);
    }

    public function testPageLinksRejectCrossDocumentPageTargets(): void
    {
        $firstDocument = new Document();
        $firstPage = $firstDocument->addPage();
        $secondDocument = new Document();
        $foreignPage = $secondDocument->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided link target page belongs to a different document.');

        $firstPage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::page($foreignPage));
    }

    public function testDocumentOutlinesRejectCrossDocumentPageTargets(): void
    {
        $document = new Document();
        $document->addPage();
        $foreignDocument = new Document();
        $foreignPage = $foreignDocument->addPage();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided start page does not belong to this document.');

        $document->addOutline(OutlineItem::toPage('Foreign', $foreignPage));
    }

    public function testPageLinksRejectCrossDocumentAnchorTargets(): void
    {
        $firstDocument = new Document();
        $firstPage = $firstDocument->addPage();
        $secondDocument = new Document();
        $foreignAnchor = $secondDocument->addPage()->addAnchor(700.0);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided link target anchor belongs to a different document.');

        $firstPage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::anchor($foreignAnchor));
    }

    public function testDocumentOutlinesRejectCrossDocumentAnchorTargets(): void
    {
        $document = new Document();
        $document->addPage();
        $foreignDocument = new Document();
        $foreignAnchor = $foreignDocument->addPage()->addAnchor(700.0);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('The provided outline target anchor does not belong to this document.');

        $document->addOutline(OutlineItem::toAnchor('Foreign', $foreignAnchor));
    }

    public function testOutputSerializesExternalUrlLinkAnnotations(): void
    {
        $document = new Document();
        $page = $document->addPage();
        $page->drawText('Website', 50, 700);
        $page->addLink(
            LinkRect::of(50, 700, 120, 16),
            LinkTarget::url('https://example.com')
        );

        $output = $document->output();

        self::assertStringContainsString('/Subtype /Link', $output);
        self::assertStringContainsString('/Annots [', $output);
        self::assertStringContainsString('/Rect [50 700 170 716]', $output);
        self::assertStringContainsString('/A << /S /URI /URI (https://example.com) >>', $output);
    }

    public function testOutputSerializesInternalPageLinkAnnotations(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $secondPage = $document->addPage();
        $firstPage->addLink(LinkRect::of(50, 680, 160, 16), LinkTarget::page($secondPage));

        $output = $document->output();

        self::assertStringContainsString('/Subtype /Link', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 841\.89\]/', $output);
    }

    public function testOutputSerializesInternalPagePositionLinkAnnotations(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $secondPage = $document->addPage();
        $firstPage->addLink(LinkRect::of(50, 680, 160, 16), LinkTarget::pageAt($secondPage, 700.0));

        $output = $document->output();

        self::assertStringContainsString('/Subtype /Link', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 700\]/', $output);
    }

    public function testOutputSerializesInternalAnchorLinkAnnotations(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $secondPage = $document->addPage();
        $anchor = $secondPage->addAnchor(650.0);
        $firstPage->addLink(LinkRect::of(50, 680, 160, 16), LinkTarget::anchor($anchor));

        $output = $document->output();

        self::assertStringContainsString('/Subtype /Link', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 650\]/', $output);
    }

    public function testOutputSerializesFlatOutlinesToPagesAndUrls(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $secondPage = $document->addPage();
        $anchor = $secondPage->addAnchor(620.0);
        $document->addOutline(
            OutlineItem::toPage('Introduction', $firstPage),
            OutlineItem::toPageAt('Results', $secondPage, 700.0),
            OutlineItem::toAnchor('Appendix anchor', $anchor),
            OutlineItem::toUrl('Company website', 'https://example.com')
        );

        $output = $document->output();

        self::assertStringContainsString('/Outlines', $output);
        self::assertStringContainsString('/Title (Introduction)', $output);
        self::assertStringContainsString('/Title (Results)', $output);
        self::assertStringContainsString('/Title (Appendix anchor)', $output);
        self::assertStringContainsString('/Title (Company website)', $output);
        self::assertStringContainsString('/A << /S /URI /URI (https://example.com) >>', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 841\.89\]/', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 700\]/', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 620\]/', $output);
    }

    public function testOutputSerializesNestedOutlineTrees(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $secondPage = $document->addPage();
        $thirdPage = $document->addPage();
        $anchor = $secondPage->addAnchor(620.0);

        $document->addOutline(
            OutlineItem::toPage('Introduction', $firstPage)->withChildren(
                OutlineItem::toPageAt('Background', $secondPage, 700.0),
                OutlineItem::toAnchor('Scope', $anchor)->withChildren(
                    OutlineItem::toUrl('Website', 'https://example.com/docs')
                )
            ),
            OutlineItem::toPage('Appendix', $thirdPage)
        );

        $output = $document->output();

        self::assertStringContainsString('/Outlines', $output);
        self::assertStringContainsString('/Title (Introduction)', $output);
        self::assertStringContainsString('/Title (Background)', $output);
        self::assertStringContainsString('/Title (Scope)', $output);
        self::assertStringContainsString('/Title (Website)', $output);
        self::assertStringContainsString('/Title (Appendix)', $output);
        self::assertMatchesRegularExpression('/<< \/Type \/Outlines \/First \d+ 0 R \/Last \d+ 0 R \/Count 5 >>/', $output);
        self::assertMatchesRegularExpression(
            '/\/Title \(Introduction\) .*\/First \d+ 0 R \/Last \d+ 0 R \/Count 3 .*\/Dest \[\d+ 0 R \/FitH 841\.89\]/s',
            $output
        );
        self::assertMatchesRegularExpression(
            '/\/Title \(Scope\) .*\/First \d+ 0 R \/Last \d+ 0 R \/Count 1 .*\/Dest \[\d+ 0 R \/FitH 620\]/s',
            $output
        );
        self::assertStringContainsString('/A << /S /URI /URI (https://example.com/docs) >>', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 700\]/', $output);
    }

    public function testNavigationOutputIsDeterministicForIdenticalInput(): void
    {
        $firstDocument = $this->navigableDocument();
        $secondDocument = $this->navigableDocument();

        self::assertSame($firstDocument->output(), $secondDocument->output());
    }

    public function testNavigationCoexistsWithTemplatesPageNumbersAndMixedContentFlow(): void
    {
        $document = (new Document())->setDefaultPageTemplate(new class () implements PageTemplate {
            public function apply(Page $page): void
            {
                $page->drawRect(40, 800, 120, 18, 1.0, RectangleStyle::fill(Color::rgb(245, 245, 245)));
                $page->drawText('Header', 50, 806);
            }
        });

        $startPage = $document->addPage();
        $result = $document->flowContent(
            ContentSequence::of(
                TextContentBlock::of('Alpha Beta Gamma Delta Alpha Beta Gamma Delta')
            ),
            $startPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 60, 28.8),
                continuation: FlowRegion::of(50, 780, 60, 28.8)
            )
        );
        $document->numberPages(PageNumberRegion::of(40, 30, 120, TextAlignment::Center));
        $anchor = $result->lastPage()->addAnchor(760.0);
        $document->addOutline(OutlineItem::toAnchor('Start', $anchor));
        $startPage->addLink(LinkRect::of(50, 760, 80, 16), LinkTarget::anchor($anchor));

        $output = $document->output();

        self::assertSame(3, $result->pagesUsed());
        self::assertStringContainsString('(Header) Tj', $output);
        self::assertStringContainsString('/Subtype /Link', $output);
        self::assertStringContainsString('/Outlines', $output);
        self::assertStringContainsString('(1) Tj', $output);
        self::assertStringContainsString('(2) Tj', $output);
        self::assertStringContainsString('(3) Tj', $output);
    }

    private function navigableDocument(): Document
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $secondPage = $document->addPage();
        $anchor = $secondPage->addAnchor(660.0);

        $firstPage->drawText('Link label', 50, 700);
        $firstPage->addLink(LinkRect::of(50, 700, 120, 16), LinkTarget::url('https://example.com'));
        $firstPage->addLink(LinkRect::of(50, 680, 120, 16), LinkTarget::page($secondPage));
        $firstPage->addLink(LinkRect::of(50, 660, 120, 16), LinkTarget::anchor($anchor));
        $document->addOutline(
            OutlineItem::toPage('First', $firstPage)->withChildren(
                OutlineItem::toAnchor('Second', $anchor),
                OutlineItem::toUrl('Docs', 'https://example.com/docs')
            ),
            OutlineItem::toUrl('Site', 'https://example.com')
        );

        return $document;
    }
}
