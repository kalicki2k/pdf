<?php

declare(strict_types=1);

namespace Kalle\Pdf;

/**
 * A static page decoration applied eagerly when a page is created.
 */
interface PageTemplate
{
    public function apply(Page $page): void;
}
