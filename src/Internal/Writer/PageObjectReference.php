<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Writer;

use Kalle\Pdf\Internal\Document\PageDefinition;

final readonly class PageObjectReference
{
    /**
     * @param list<int> $annotationObjectIds
     */
    public function __construct(
        public PageDefinition $page,
        public int $pageObjectId,
        public int $contentObjectId,
        public array $annotationObjectIds = []
    ) {}
}
