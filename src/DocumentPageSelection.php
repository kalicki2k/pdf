<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

/**
 * A 1-based page selection evaluated against another in-memory kalle/pdf document.
 *
 * Explicit page lists preserve the provided order. Repeated pages are rejected in this
 * milestone so internal page and anchor link remapping stays unambiguous.
 */
final readonly class DocumentPageSelection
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
        self::assertPageNumber($fromPage, 'Document page selection start');
        self::assertPageNumber($toPage, 'Document page selection end');

        if ($toPage < $fromPage) {
            throw new ValidationException(
                'Document page selection end must be greater than or equal to the start page.'
            );
        }

        return new self($fromPage, $toPage, null);
    }

    /**
     * @throws ValidationException
     */
    public static function pages(int ...$pages): self
    {
        if ($pages === []) {
            throw new ValidationException('Document page selection must contain at least one explicit page.');
        }

        $seen = [];

        foreach ($pages as $page) {
            self::assertPageNumber($page, 'Document page selection page');

            if (isset($seen[$page])) {
                throw new ValidationException(sprintf(
                    'Document page selection page %d is duplicated; repeated source pages are not supported in this milestone.',
                    $page
                ));
            }

            $seen[$page] = true;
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
                        'The provided document page selection references page %d, but the source document contains only %d pages.',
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
                    'The provided document page selection ends at page %d, but the source document contains only %d pages.',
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
