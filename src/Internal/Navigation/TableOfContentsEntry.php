<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Navigation;

use Kalle\Pdf\LinkTarget;

final readonly class TableOfContentsEntry
{
    public function __construct(
        private string $title,
        private int $depth,
        private LinkTarget $target,
        private ?string $pageNumberLabel
    ) {}

    public function title(): string
    {
        return $this->title;
    }

    public function depth(): int
    {
        return $this->depth;
    }

    public function target(): LinkTarget
    {
        return $this->target;
    }

    public function pageNumberLabel(): ?string
    {
        return $this->pageNumberLabel;
    }
}
