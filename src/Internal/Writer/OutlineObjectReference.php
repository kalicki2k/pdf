<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Writer;

use Kalle\Pdf\Internal\Navigation\OutlineItemDefinition;

final readonly class OutlineObjectReference
{
    /**
     * @param list<OutlineObjectReference> $children
     */
    public function __construct(
        public OutlineItemDefinition $outline,
        public int $objectId,
        public array $children = []
    ) {}
}
