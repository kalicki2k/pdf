<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Navigation;

use Kalle\Pdf\LinkRect;

final readonly class PageLinkDefinition
{
    public function __construct(
        private LinkRect $rect,
        private LinkTargetDefinition $target
    ) {}

    public function rect(): LinkRect
    {
        return $this->rect;
    }

    public function target(): LinkTargetDefinition
    {
        return $this->target;
    }
}
