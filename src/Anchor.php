<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

final readonly class Anchor
{
    private function __construct(
        private Page $page,
        private float $y,
        private ?string $documentContextId
    ) {}

    /**
     * @throws ValidationException
     */
    public static function on(Page $page, float $y): self
    {
        if (!is_finite($y)) {
            throw new ValidationException('Anchor y must be a finite number in PDF points.');
        }

        return new self($page, $y, $page->documentContextId());
    }

    /**
     * @internal
     */
    public function page(): Page
    {
        return $this->page;
    }

    public function y(): float
    {
        return $this->y;
    }

    /**
     * @internal
     */
    public function documentContextId(): ?string
    {
        return $this->documentContextId;
    }
}
