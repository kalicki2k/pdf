<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

final readonly class TableOfContentsOptions
{
    private function __construct(
        private ?string $title,
        private float $titleFontSize,
        private float $entryFontSize,
        private ?float $lineHeight,
        private float $indentation,
        private bool $showPageNumbers,
        private bool $showDottedLeaders,
        private ?TextOptions $textOptions
    ) {}

    public static function default(): self
    {
        return new self('Contents', 18.0, 12.0, null, 16.0, true, false, null);
    }

    /**
     * @throws ValidationException
     */
    public function withTitle(string $title): self
    {
        self::assertNonEmptyText($title, 'Table of contents title');

        return new self(
            $title,
            $this->titleFontSize,
            $this->entryFontSize,
            $this->lineHeight,
            $this->indentation,
            $this->showPageNumbers,
            $this->showDottedLeaders,
            $this->textOptions
        );
    }

    public function withoutTitle(): self
    {
        return new self(
            null,
            $this->titleFontSize,
            $this->entryFontSize,
            $this->lineHeight,
            $this->indentation,
            $this->showPageNumbers,
            $this->showDottedLeaders,
            $this->textOptions
        );
    }

    /**
     * @throws ValidationException
     */
    public function withTitleFontSize(float $titleFontSize): self
    {
        self::assertPositiveFinite($titleFontSize, 'Table of contents title font size');

        return new self(
            $this->title,
            $titleFontSize,
            $this->entryFontSize,
            $this->lineHeight,
            $this->indentation,
            $this->showPageNumbers,
            $this->showDottedLeaders,
            $this->textOptions
        );
    }

    /**
     * @throws ValidationException
     */
    public function withEntryFontSize(float $entryFontSize): self
    {
        self::assertPositiveFinite($entryFontSize, 'Table of contents entry font size');

        return new self(
            $this->title,
            $this->titleFontSize,
            $entryFontSize,
            $this->lineHeight,
            $this->indentation,
            $this->showPageNumbers,
            $this->showDottedLeaders,
            $this->textOptions
        );
    }

    /**
     * @throws ValidationException
     */
    public function withLineHeight(float $lineHeight): self
    {
        self::assertPositiveFinite($lineHeight, 'Table of contents line height');

        return new self(
            $this->title,
            $this->titleFontSize,
            $this->entryFontSize,
            $lineHeight,
            $this->indentation,
            $this->showPageNumbers,
            $this->showDottedLeaders,
            $this->textOptions
        );
    }

    /**
     * @throws ValidationException
     */
    public function withIndentation(float $indentation): self
    {
        self::assertNonNegativeFinite($indentation, 'Table of contents indentation');

        return new self(
            $this->title,
            $this->titleFontSize,
            $this->entryFontSize,
            $this->lineHeight,
            $indentation,
            $this->showPageNumbers,
            $this->showDottedLeaders,
            $this->textOptions
        );
    }

    public function withoutPageNumbers(): self
    {
        return new self(
            $this->title,
            $this->titleFontSize,
            $this->entryFontSize,
            $this->lineHeight,
            $this->indentation,
            false,
            $this->showDottedLeaders,
            $this->textOptions
        );
    }

    public function withDottedLeaders(): self
    {
        return new self(
            $this->title,
            $this->titleFontSize,
            $this->entryFontSize,
            $this->lineHeight,
            $this->indentation,
            $this->showPageNumbers,
            true,
            $this->textOptions
        );
    }

    public function withTextOptions(TextOptions $textOptions): self
    {
        return new self(
            $this->title,
            $this->titleFontSize,
            $this->entryFontSize,
            $this->lineHeight,
            $this->indentation,
            $this->showPageNumbers,
            $this->showDottedLeaders,
            $textOptions
        );
    }

    public function title(): ?string
    {
        return $this->title;
    }

    public function titleFontSize(): float
    {
        return $this->titleFontSize;
    }

    public function entryFontSize(): float
    {
        return $this->entryFontSize;
    }

    public function lineHeight(): ?float
    {
        return $this->lineHeight;
    }

    public function indentation(): float
    {
        return $this->indentation;
    }

    public function showPageNumbers(): bool
    {
        return $this->showPageNumbers;
    }

    public function showDottedLeaders(): bool
    {
        return $this->showDottedLeaders;
    }

    public function textOptions(): ?TextOptions
    {
        return $this->textOptions;
    }

    private static function assertNonEmptyText(string $value, string $name): void
    {
        if ($value === '') {
            throw new ValidationException(sprintf('%s must not be empty.', $name));
        }
    }

    private static function assertPositiveFinite(float $value, string $name): void
    {
        if (!is_finite($value) || $value <= 0.0) {
            throw new ValidationException(sprintf('%s must be a positive finite number in PDF points.', $name));
        }
    }

    private static function assertNonNegativeFinite(float $value, string $name): void
    {
        if (!is_finite($value) || $value < 0.0) {
            throw new ValidationException(sprintf('%s must be a non-negative finite number in PDF points.', $name));
        }
    }
}
