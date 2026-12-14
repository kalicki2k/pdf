<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

final readonly class LinkTarget
{
    private function __construct(
        private ?string $url = null,
        private ?Page $page = null,
        private ?float $pageY = null,
        private ?Anchor $anchor = null
    ) {}

    /**
     * @throws ValidationException
     */
    public static function url(string $url): self
    {
        if ($url === '') {
            throw new ValidationException('Link URL must not be empty.');
        }

        if (!preg_match('/^[A-Za-z][A-Za-z0-9+.-]*:/', $url)) {
            throw new ValidationException('Link URL must be an absolute URI.');
        }

        return new self($url, null);
    }

    public static function page(Page $page): self
    {
        return new self(null, $page);
    }

    /**
     * @throws ValidationException
     */
    public static function pageAt(Page $page, float $y): self
    {
        self::assertCoordinate($y, 'Link destination y');

        return new self(null, $page, $y);
    }

    public static function anchor(Anchor $anchor): self
    {
        return new self(null, $anchor->page(), $anchor->y(), $anchor);
    }

    public function isUrl(): bool
    {
        return $this->url !== null;
    }

    public function isPage(): bool
    {
        return $this->page !== null;
    }

    /**
     * @internal
     */
    public function urlValue(): ?string
    {
        return $this->url;
    }

    /**
     * @internal
     */
    public function pageTarget(): ?Page
    {
        return $this->page;
    }

    /**
     * @internal
     */
    public function pageY(): ?float
    {
        return $this->pageY;
    }

    /**
     * @internal
     */
    public function anchorTarget(): ?Anchor
    {
        return $this->anchor;
    }

    /**
     * @throws ValidationException
     */
    private static function assertCoordinate(float $value, string $name): void
    {
        if (!is_finite($value)) {
            throw new ValidationException(sprintf('%s must be a finite number in PDF points.', $name));
        }
    }
}
