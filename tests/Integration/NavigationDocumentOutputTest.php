<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Color;
use Kalle\Pdf\ContentFlowPlan;
use Kalle\Pdf\ContentSequence;
use Kalle\Pdf\Document;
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

final class NavigationDocumentOutputTest extends TestCase
{
    public function testOutputSupportsLinksAndOutlinesInANavigableMultiPageDocument(): void
    {
        $document = (new Document())
            ->setTitle('Navigation demo')
            ->setAuthor('kalle/pdf tests')
            ->setDefaultPageTemplate(new class () implements PageTemplate {
                public function apply(Page $page): void
                {
                    $page->drawRect(40, 800, 120, 18, 1.0, RectangleStyle::fill(Color::rgb(245, 245, 245)));
                    $page->drawText('Template Header', 50, 806);
                }
            });

        $firstPage = $document->addPage();
        $flowResult = $document->flowContent(
            ContentSequence::of(
                TextContentBlock::of('Overview section'),
                TextContentBlock::of('Alpha Beta Gamma Delta Alpha Beta Gamma Delta')
            ),
            $firstPage,
            ContentFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 80, 43.2),
                continuation: FlowRegion::of(50, 780, 80, 28.8)
            )
        );
        $lastPage = $flowResult->lastPage();
        $firstAnchor = $firstPage->addAnchor(760.0);
        $continuationAnchor = $lastPage->addAnchor(720.0);

        $firstPage->addLink(
            LinkRect::of(50, 740, 120, 16),
            LinkTarget::url('https://example.com')
        );
        $firstPage->addLink(
            LinkRect::of(50, 720, 160, 16),
            LinkTarget::page($lastPage)
        );
        $firstPage->addLink(
            LinkRect::of(50, 700, 160, 16),
            LinkTarget::pageAt($lastPage, 720.0)
        );
        $firstPage->addLink(
            LinkRect::of(50, 680, 160, 16),
            LinkTarget::anchor($continuationAnchor)
        );

        $document->addOutline(
            OutlineItem::toAnchor('Overview', $firstAnchor)->withChildren(
                OutlineItem::toPageAt('Continuation', $lastPage, 720.0),
                OutlineItem::toAnchor('Continuation anchor', $continuationAnchor),
                OutlineItem::toUrl('Website', 'https://example.com')
            ),
            OutlineItem::toPage('Last page top', $lastPage)
        );
        $document->numberPages(PageNumberRegion::of(40, 30, 120, TextAlignment::Center));

        $output = $document->output();

        self::assertSame($output, $document->output());
        self::assertStringContainsString('/Title (Navigation demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString('/Count 3', $output);
        self::assertGreaterThanOrEqual(4, substr_count($output, '/Subtype /Link'));
        self::assertStringContainsString('/Outlines', $output);
        self::assertStringContainsString('/Title (Overview)', $output);
        self::assertStringContainsString('/Title (Continuation)', $output);
        self::assertStringContainsString('/Title (Continuation anchor)', $output);
        self::assertStringContainsString('/Title (Website)', $output);
        self::assertStringContainsString('/Title (Last page top)', $output);
        self::assertStringContainsString('/A << /S /URI /URI (https://example.com) >>', $output);
        self::assertStringContainsString('/Rect [50 740 170 756]', $output);
        self::assertMatchesRegularExpression('/<< \/Type \/Outlines \/First \d+ 0 R \/Last \d+ 0 R \/Count 5 >>/', $output);
        self::assertMatchesRegularExpression('/\/Title \(Overview\) .*\/First \d+ 0 R \/Last \d+ 0 R \/Count 3 .*\/Dest \[\d+ 0 R \/FitH 760\]/s', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 841\.89\]/', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 760\]/', $output);
        self::assertMatchesRegularExpression('/\/Dest \[\d+ 0 R \/FitH 720\]/', $output);
        self::assertSame(3, substr_count($output, '(Template Header) Tj'));
        self::assertStringContainsString('(1) Tj', $output);
        self::assertStringContainsString('(2) Tj', $output);
        self::assertStringContainsString('(3) Tj', $output);
        self::assertStringEndsWith('%%EOF', $output);
    }
}
