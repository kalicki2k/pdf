<?php

declare(strict_types=1);

namespace Kalle\Pdf;

/**
 * Placement for same-library document page import.
 */
final readonly class DocumentImportPlacement
{
    private function __construct(
        private string $kind,
        private ?Page $referencePage
    ) {}

    public static function end(): self
    {
        return new self('end', null);
    }

    public static function before(Page $referencePage): self
    {
        return new self('before', $referencePage);
    }

    public static function after(Page $referencePage): self
    {
        return new self('after', $referencePage);
    }

    /**
     * @internal
     */
    public function isEnd(): bool
    {
        return $this->kind === 'end';
    }

    /**
     * @internal
     */
    public function isBefore(): bool
    {
        return $this->kind === 'before';
    }

    /**
     * @internal
     */
    public function isAfter(): bool
    {
        return $this->kind === 'after';
    }

    /**
     * @internal
     */
    public function referencePage(): ?Page
    {
        return $this->referencePage;
    }
}
