<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Writer;

use Kalle\Pdf\Internal\Content\DrawImageOperation;
use Kalle\Pdf\Internal\Content\DrawImportedPdfPageOperation;
use Kalle\Pdf\Internal\Content\DrawLineOperation;
use Kalle\Pdf\Internal\Content\DrawRectOperation;
use Kalle\Pdf\Internal\Content\DrawTextOperation;
use Kalle\Pdf\Internal\Content\PageOperation;
use Kalle\Pdf\Internal\Document\PageDefinition;
use Kalle\Pdf\Internal\Image\ImageAssetCollection;
use LogicException;

final class PageResourcePlanner
{
    public function __construct(
        private readonly ImageAssetCollection $imageAssets
    ) {}

    public function plan(PageDefinition $page, ResourceRegistry $resources): PageResourceUsage
    {
        $usage = new PageResourceUsage();

        foreach ($page->operations() as $operation) {
            $this->planOperation($operation, $resources, $usage);
        }

        return $usage;
    }

    private function planOperation(PageOperation $operation, ResourceRegistry $resources, PageResourceUsage $usage): void
    {
        if ($operation instanceof DrawTextOperation) {
            $font = $operation->textRun()->font();
            $resources->registerFont($font);
            $usage->addFont($font);

            return;
        }

        if ($operation instanceof DrawImageOperation) {
            $resources->registerImage($operation->image());
            $usage->addImage($operation->image());
            $this->imageAssets->imageFor($operation->image());

            return;
        }

        if ($operation instanceof DrawImportedPdfPageOperation) {
            $resources->registerImportedPage($operation->page());
            $usage->addImportedPage($operation->page());

            return;
        }

        if ($operation instanceof DrawLineOperation || $operation instanceof DrawRectOperation) {
            return;
        }

        throw new LogicException(sprintf('Unsupported page operation during resource planning: %s', $operation::class));
    }
}
