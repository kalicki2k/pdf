<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

final readonly class OutlineItem
{
    /**
     * @param list<OutlineItem> $children
     */
    private function __construct(
        private string $title,
        private LinkTarget $target,
        private array $children = []
    ) {}

    /**
     * @throws ValidationException
     */
    public static function toPage(string $title, Page $page): self
    {
        self::assertTitle($title);

        return new self($title, LinkTarget::page($page));
    }

    /**
     * @throws ValidationException
     */
    public static function toPageAt(string $title, Page $page, float $y): self
    {
        self::assertTitle($title);

        return new self($title, LinkTarget::pageAt($page, $y));
    }

    /**
     * @throws ValidationException
     */
    public static function toAnchor(string $title, Anchor $anchor): self
    {
        self::assertTitle($title);

        return new self($title, LinkTarget::anchor($anchor));
    }

    /**
     * @throws ValidationException
     */
    public static function toUrl(string $title, string $url): self
    {
        self::assertTitle($title);

        return new self($title, LinkTarget::url($url));
    }

    public function title(): string
    {
        return $this->title;
    }

    /**
     * @param OutlineItem ...$children
     */
    public function withChildren(OutlineItem ...$children): self
    {
        return new self($this->title, $this->target, array_values($children));
    }

    /**
     * @internal
     */
    public function target(): LinkTarget
    {
        return $this->target;
    }

    /**
     * @internal
     *
     * @return list<OutlineItem>
     */
    public function children(): array
    {
        return $this->children;
    }

    /**
     * @throws ValidationException
     */
    private static function assertTitle(string $title): void
    {
        if ($title === '') {
            throw new ValidationException('Outline titles must not be empty.');
        }
    }
}
