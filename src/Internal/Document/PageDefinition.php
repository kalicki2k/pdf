<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Document;

use Kalle\Pdf\Internal\Content\PageOperation;
use Kalle\Pdf\Internal\Navigation\PageLinkDefinition;
use Kalle\Pdf\PageSize;

final readonly class PageDefinition
{
    /**
     * @param list<PageOperation> $operations
     * @param list<PageLinkDefinition> $links
     */
    public function __construct(
        private PageSize $size,
        private array $operations,
        private array $links
    ) {}

    public function size(): PageSize
    {
        return $this->size;
    }

    /**
     * @return list<PageOperation>
     */
    public function operations(): array
    {
        return $this->operations;
    }

    /**
     * @return list<PageLinkDefinition>
     */
    public function links(): array
    {
        return $this->links;
    }
}
