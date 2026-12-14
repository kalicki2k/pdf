<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\Internal\Content\DrawTextOperation;
use Kalle\Pdf\Internal\Document\DocumentDefinitionBuilder;
use Kalle\Pdf\Internal\Document\PageDefinition;
use Kalle\Pdf\LinkRect;
use Kalle\Pdf\LinkTarget;
use Kalle\Pdf\OutlineItem;
use Kalle\Pdf\PageSize;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

final class DocumentDefinitionBuilderTest extends TestCase
{
    public function testBuilderCreatesStableWriteTimeSnapshotFromDocumentState(): void
    {
        $document = (new Document())
            ->setTitle('Snapshot Title')
            ->setAuthor('Kalle');
        $font = $document->registerFont($this->ttfFixturePath());

        $firstPage = $document->addPage();
        $firstPage->drawText('First', 50, 780, 12.0, TextOptions::withFont($font));
        $firstPage->drawImage($this->jpegFixturePath(), 10, 20, 100, 50);
        $firstPage->addLink(LinkRect::of(50, 760, 80, 16), LinkTarget::url('https://example.com'));
        $anchor = $firstPage->addAnchor(720.0);

        $secondPage = $document->addPage(new PageSize(300.0, 500.0));
        $secondPage->drawRect(20, 30, 40, 50);
        $firstPage->addLink(LinkRect::of(50, 730, 80, 16), LinkTarget::anchor($anchor));
        $document->addOutline(OutlineItem::toPageAt('Second page', $secondPage, 450.0));

        $definition = (new DocumentDefinitionBuilder())->build($document);

        $firstPage->drawLine(1, 2, 3, 4);
        $firstPage->addLink(LinkRect::of(10, 10, 20, 20), LinkTarget::url('https://mutated.example'));
        $document->addPage();
        $document->setSubject('Mutated after snapshot');
        $document->addOutline(OutlineItem::toUrl('Late mutation', 'https://late.example'));

        self::assertCount(2, $definition->pages());
        self::assertSame(595.28, $definition->pages()[0]->size()->width());
        self::assertSame(841.89, $definition->pages()[0]->size()->height());
        self::assertSame(300.0, $definition->pages()[1]->size()->width());
        self::assertSame(500.0, $definition->pages()[1]->size()->height());
        self::assertCount(2, $definition->pages()[0]->operations());
        self::assertCount(1, $definition->pages()[1]->operations());
        self::assertCount(2, $definition->pages()[0]->links());
        self::assertCount(0, $definition->pages()[1]->links());
        self::assertNull($definition->pages()[0]->links()[0]->target()->pageY());
        self::assertSame(720.0, $definition->pages()[0]->links()[1]->target()->pageY());
        self::assertSame(
            ['Title' => 'Snapshot Title', 'Author' => 'Kalle'],
            $definition->metadata()->entries()
        );
        self::assertCount(1, $definition->imageAssets()->images());
        self::assertCount(1, $definition->fontAssets()->fonts());
        self::assertCount(1, $definition->outlines());
        self::assertSame(450.0, $definition->outlines()[0]->target()->pageY());
    }

    public function testBuilderPreservesNestedOutlineTrees(): void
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

        $definition = (new DocumentDefinitionBuilder())->build($document);

        self::assertCount(2, $definition->outlines());
        self::assertSame('Introduction', $definition->outlines()[0]->title());
        self::assertCount(2, $definition->outlines()[0]->children());
        self::assertSame('Background', $definition->outlines()[0]->children()[0]->title());
        self::assertSame(700.0, $definition->outlines()[0]->children()[0]->target()->pageY());
        self::assertSame('Scope', $definition->outlines()[0]->children()[1]->title());
        self::assertSame(620.0, $definition->outlines()[0]->children()[1]->target()->pageY());
        self::assertCount(1, $definition->outlines()[0]->children()[1]->children());
        self::assertTrue($definition->outlines()[0]->children()[1]->children()[0]->target()->isUrl());
        self::assertSame('Appendix', $definition->outlines()[1]->title());
    }

    public function testBuilderResolvesCurrentPageOrderAndNavigationTargetsAfterReordering(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $secondPage = $document->addPage();
        $thirdPage = $document->addPage();

        $firstPage->drawText('First page', 50, 780);
        $secondPage->drawText('Second page', 50, 780);
        $thirdPage->drawText('Third page', 50, 780);
        $anchor = $secondPage->addAnchor(650.0);
        $firstPage->addLink(LinkRect::of(50, 740, 120, 16), LinkTarget::page($thirdPage));
        $firstPage->addLink(LinkRect::of(50, 720, 120, 16), LinkTarget::anchor($anchor));
        $document->addOutline(
            OutlineItem::toPage('Third page top', $thirdPage),
            OutlineItem::toAnchor('Second anchor', $anchor)
        );

        $document->movePageBefore($thirdPage, $firstPage);

        $definition = (new DocumentDefinitionBuilder())->build($document);

        self::assertCount(3, $definition->pages());
        self::assertSame(
            'Third page',
            $this->firstTextOperation($definition->pages()[0])->textRun()->text()
        );
        self::assertSame(
            'First page',
            $this->firstTextOperation($definition->pages()[1])->textRun()->text()
        );
        self::assertSame(
            'Second page',
            $this->firstTextOperation($definition->pages()[2])->textRun()->text()
        );
        self::assertSame(0, $definition->pages()[1]->links()[0]->target()->pageIndex());
        self::assertNull($definition->pages()[1]->links()[0]->target()->pageY());
        self::assertSame(2, $definition->pages()[1]->links()[1]->target()->pageIndex());
        self::assertSame(650.0, $definition->pages()[1]->links()[1]->target()->pageY());
        self::assertSame(0, $definition->outlines()[0]->target()->pageIndex());
        self::assertSame(2, $definition->outlines()[1]->target()->pageIndex());
        self::assertSame(650.0, $definition->outlines()[1]->target()->pageY());
    }

    private function firstTextOperation(PageDefinition $page): DrawTextOperation
    {
        $operation = $page->operations()[0] ?? null;
        self::assertInstanceOf(DrawTextOperation::class, $operation);

        return $operation;
    }

    private function jpegFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/images/sample.jpg';
    }

    private function ttfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';
    }
}
