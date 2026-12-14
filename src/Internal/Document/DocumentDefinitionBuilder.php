<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Document;

use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\InvalidDocumentException;
use Kalle\Pdf\Internal\Navigation\LinkTargetDefinition;
use Kalle\Pdf\Internal\Navigation\OutlineItemDefinition;
use Kalle\Pdf\Internal\Navigation\PageLinkDefinition;
use Kalle\Pdf\LinkTarget;
use Kalle\Pdf\OutlineItem;
use Kalle\Pdf\Page;

final class DocumentDefinitionBuilder
{
    public function build(Document $document): DocumentDefinition
    {
        $pageIndices = [];
        foreach ($document->pages() as $index => $page) {
            $pageIndices[spl_object_id($page)] = $index;
        }

        $pages = array_map(
            fn (Page $page): PageDefinition => new PageDefinition(
                $page->size(),
                $page->operations(),
                array_map(
                    fn (array $link): PageLinkDefinition => new PageLinkDefinition(
                        $link['rect'],
                        $this->resolveLinkTarget($link['target'], $pageIndices)
                    ),
                    $page->links()
                )
            ),
            $document->pages()
        );

        $outlines = array_map(
            fn (OutlineItem $item): OutlineItemDefinition => $this->buildOutlineDefinition($item, $pageIndices),
            $document->outlines()
        );

        return new DocumentDefinition(
            $pages,
            $document->metadata(),
            $document->imageAssetStore()->snapshot(),
            $document->fontAssetStore()->snapshot(),
            $document->importedPdfAssetStore()->snapshot(),
            $outlines
        );
    }

    /**
     * @param array<int, int> $pageIndices
     */
    private function resolveLinkTarget(LinkTarget $target, array $pageIndices): LinkTargetDefinition
    {
        if ($target->isUrl()) {
            return LinkTargetDefinition::url($target->urlValue() ?? '');
        }

        $page = $target->pageTarget();

        if ($page === null) {
            throw new InvalidDocumentException('Link and outline targets must resolve to a URL or a page.');
        }

        $pageIndex = $pageIndices[spl_object_id($page)] ?? null;

        if ($pageIndex === null) {
            throw new InvalidDocumentException('A link or outline target page is not part of this document.');
        }

        return LinkTargetDefinition::page($pageIndex, $target->pageY());
    }

    /**
     * @param array<int, int> $pageIndices
     */
    private function buildOutlineDefinition(OutlineItem $item, array $pageIndices): OutlineItemDefinition
    {
        return new OutlineItemDefinition(
            $item->title(),
            $this->resolveLinkTarget($item->target(), $pageIndices),
            array_map(
                fn (OutlineItem $child): OutlineItemDefinition => $this->buildOutlineDefinition($child, $pageIndices),
                $item->children()
            )
        );
    }
}
