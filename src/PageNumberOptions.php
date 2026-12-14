<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

/**
 * Formatting options for eager document-level page numbering.
 */
final readonly class PageNumberOptions
{
    private function __construct(
        private int $startingNumber,
        private string $prefix,
        private string $suffix,
        private float $fontSize,
        private ?TextOptions $textOptions,
        private PageSelection $selection,
        private ?string $currentOfTotalSeparator
    ) {}

    /**
     * @throws ValidationException
     */
    public static function startingAt(int $startingNumber): self
    {
        self::assertStartingNumber($startingNumber);

        return new self($startingNumber, '', '', 12.0, null, PageSelection::all(), null);
    }

    public function withPrefix(string $prefix): self
    {
        return new self(
            $this->startingNumber,
            $prefix,
            $this->suffix,
            $this->fontSize,
            $this->textOptions,
            $this->selection,
            $this->currentOfTotalSeparator
        );
    }

    public function withSuffix(string $suffix): self
    {
        return new self(
            $this->startingNumber,
            $this->prefix,
            $suffix,
            $this->fontSize,
            $this->textOptions,
            $this->selection,
            $this->currentOfTotalSeparator
        );
    }

    /**
     * @throws ValidationException
     */
    public function withFontSize(float $fontSize): self
    {
        self::assertPositiveFinite($fontSize, 'Page number font size');

        return new self(
            $this->startingNumber,
            $this->prefix,
            $this->suffix,
            $fontSize,
            $this->textOptions,
            $this->selection,
            $this->currentOfTotalSeparator
        );
    }

    public function withTextOptions(TextOptions $textOptions): self
    {
        return new self(
            $this->startingNumber,
            $this->prefix,
            $this->suffix,
            $this->fontSize,
            $textOptions,
            $this->selection,
            $this->currentOfTotalSeparator
        );
    }

    public function forSelection(PageSelection $selection): self
    {
        return new self(
            $this->startingNumber,
            $this->prefix,
            $this->suffix,
            $this->fontSize,
            $this->textOptions,
            $selection,
            $this->currentOfTotalSeparator
        );
    }

    public function withCurrentOfTotal(string $separator): self
    {
        return new self(
            $this->startingNumber,
            $this->prefix,
            $this->suffix,
            $this->fontSize,
            $this->textOptions,
            $this->selection,
            $separator
        );
    }

    public function startingNumber(): int
    {
        return $this->startingNumber;
    }

    public function prefix(): string
    {
        return $this->prefix;
    }

    public function suffix(): string
    {
        return $this->suffix;
    }

    public function fontSize(): float
    {
        return $this->fontSize;
    }

    public function textOptions(): ?TextOptions
    {
        return $this->textOptions;
    }

    public function selection(): PageSelection
    {
        return $this->selection;
    }

    public function currentOfTotalSeparator(): ?string
    {
        return $this->currentOfTotalSeparator;
    }

    private static function assertStartingNumber(int $startingNumber): void
    {
        if ($startingNumber < 1) {
            throw new ValidationException('Page numbers must start at 1 or greater.');
        }
    }

    private static function assertPositiveFinite(float $value, string $name): void
    {
        if (!is_finite($value) || $value <= 0.0) {
            throw new ValidationException(sprintf('%s must be a positive finite number in PDF points.', $name));
        }
    }
}
