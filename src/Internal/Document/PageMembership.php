<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Document;

use Kalle\Pdf\Document;
use Kalle\Pdf\Page;

final readonly class PageMembership
{
    public function __construct(private Document $document) {}

    public function contains(Page $page): bool
    {
        return in_array($page, $this->document->pages(), true);
    }
}
