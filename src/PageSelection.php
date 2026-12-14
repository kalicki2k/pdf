<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

/**
 * A 1-based page selection evaluated against the current document page order.
 */
final readonly class PageSelection
{
    private function __construct(
        private ?int $fromPage,
        private ?int $toPage
    ) {}

    public static function all(): self
    {
        return new self(null, null);
    }

    /**
     * @throws ValidationException
     */
    public static function from(int $fromPage): self
    {
        self::assertPageNumber($fromPage, 'Page selection start');

        return new self($fromPage, null);
    }

    /**
     * @throws ValidationException
     */
    public static function between(int $fromPage, int $toPage): self
    {
        self::assertPageNumber($fromPage, 'Page selection start');
        self::assertPageNumber($toPage, 'Page selection end');

        if ($toPage < $fromPage) {
            throw new ValidationException('Page selection end must be greater than or equal to the start page.');
        }

        return new self($fromPage, $toPage);
    }

    /**
     * @return list<int>
     *
     * @throws ValidationException
     *
     * @internal
     */
    public function resolvePositions(int $pageCount): array
    {
        $start = $this->fromPage ?? 1;

        if ($start > $pageCount) {
            throw new ValidationException('The provided page selection does not match any existing pages in this document.');
        }

        $end = $this->toPage === null ? $pageCount : min($this->toPage, $pageCount);

        return range($start, $end);
    }

    private static function assertPageNumber(int $value, string $name): void
    {
        if ($value < 1) {
            throw new ValidationException(sprintf('%s must be 1 or greater.', $name));
        }
    }
}
