<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\PdfImport\Syntax;

final readonly class PdfDictionaryValue
{
    /**
     * @param array<string, mixed> $entries
     */
    public function __construct(
        private array $entries
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function entries(): array
    {
        return $this->entries;
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->entries);
    }

    public function get(string $name): mixed
    {
        return $this->entries[$name] ?? null;
    }

    public function without(string ...$names): self
    {
        $entries = $this->entries;

        foreach ($names as $name) {
            unset($entries[$name]);
        }

        return new self($entries);
    }

    /**
     * @param array<string, mixed> $entries
     */
    public function withEntries(array $entries): self
    {
        return new self($entries);
    }
}
