<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

/**
 * A 1-based page selection evaluated against an external PDF page order.
 *
 * Explicit page lists preserve the provided order and may repeat the same source page
 * more than once in one import request.
 */
final readonly class PdfPageSelection
{
    /**
     * @param list<int>|null $explicitPages
     */
    private function __construct(
        private ?int $fromPage,
        private ?int $toPage,
        private ?array $explicitPages
    ) {}

    public static function all(): self
    {
        return new self(null, null, null);
    }

    /**
     * @throws ValidationException
     */
    public static function between(int $fromPage, int $toPage): self
    {
        self::assertPageNumber($fromPage, 'PDF page selection start');
        self::assertPageNumber($toPage, 'PDF page selection end');

        if ($toPage < $fromPage) {
            throw new ValidationException('PDF page selection end must be greater than or equal to the start page.');
        }

        return new self($fromPage, $toPage, null);
    }

    /**
     * @throws ValidationException
     */
    public static function pages(int ...$pages): self
    {
        if ($pages === []) {
            throw new ValidationException('PDF page selection must contain at least one explicit page.');
        }

        foreach ($pages as $page) {
            self::assertPageNumber($page, 'PDF page selection page');
        }

        return new self(null, null, array_values($pages));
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
        if ($this->explicitPages !== null) {
            foreach ($this->explicitPages as $page) {
                if ($page > $pageCount) {
                    throw new ValidationException(sprintf(
                        'The provided PDF page selection references page %d, but the source PDF contains only %d pages.',
                        $page,
                        $pageCount
                    ));
                }
            }

            return $this->explicitPages;
        }

        if ($this->fromPage !== null && $this->toPage !== null) {
            if ($this->toPage > $pageCount) {
                throw new ValidationException(sprintf(
                    'The provided PDF page selection ends at page %d, but the source PDF contains only %d pages.',
                    $this->toPage,
                    $pageCount
                ));
            }

            return range($this->fromPage, $this->toPage);
        }

        if ($pageCount === 0) {
            return [];
        }

        return range(1, $pageCount);
    }

    private static function assertPageNumber(int $value, string $name): void
    {
        if ($value < 1) {
            throw new ValidationException(sprintf('%s must be 1 or greater.', $name));
        }
    }
}
