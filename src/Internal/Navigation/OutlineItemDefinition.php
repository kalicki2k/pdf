<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Navigation;

final readonly class OutlineItemDefinition
{
    /**
     * @param list<OutlineItemDefinition> $children
     */
    public function __construct(
        private string $title,
        private LinkTargetDefinition $target,
        private array $children = []
    ) {}

    public function title(): string
    {
        return $this->title;
    }

    public function target(): LinkTargetDefinition
    {
        return $this->target;
    }

    /**
     * @return list<OutlineItemDefinition>
     */
    public function children(): array
    {
        return $this->children;
    }
}
