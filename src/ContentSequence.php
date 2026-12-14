<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

final readonly class ContentSequence
{
    /**
     * @param list<ContentBlock> $blocks
     */
    private function __construct(
        private array $blocks
    ) {}

    /**
     * @throws ValidationException
     */
    public static function of(ContentBlock ...$blocks): self
    {
        if ($blocks === []) {
            throw new ValidationException('Content sequences must contain at least one block.');
        }

        return new self(array_values($blocks));
    }

    /**
     * @return list<ContentBlock>
     */
    public function blocks(): array
    {
        return $this->blocks;
    }
}
