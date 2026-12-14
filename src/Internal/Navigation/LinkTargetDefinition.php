<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Navigation;

final readonly class LinkTargetDefinition
{
    private function __construct(
        private ?string $url = null,
        private ?int $pageIndex = null,
        private ?float $pageY = null
    ) {}

    public static function url(string $url): self
    {
        return new self($url, null);
    }

    public static function page(int $pageIndex, ?float $pageY = null): self
    {
        return new self(null, $pageIndex, $pageY);
    }

    public function isUrl(): bool
    {
        return $this->url !== null;
    }

    public function isPage(): bool
    {
        return $this->pageIndex !== null;
    }

    public function urlValue(): string
    {
        return $this->url ?? '';
    }

    public function pageIndex(): int
    {
        return $this->pageIndex ?? -1;
    }

    public function pageY(): ?float
    {
        return $this->pageY;
    }
}
