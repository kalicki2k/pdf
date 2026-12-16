<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

/**
 * A piece of text in one font, with the language it is in and the OpenType features it asks for, which shape it.
 */
final readonly class TextRun
{
    /**
     * @param string $language the language of the text as a BCP 47 tag, which selects the language system of the
     *                         font's scripts; empty when the text names no language
     * @param array<string, bool> $features OpenType features by tag, switched on or off
     * @param list<FontReference> $fallbackFonts take the characters of the text that its font does not cover, before the fallback fonts of the document
     */
    public function __construct(
        private string $text,
        private FontReference $font,
        private string $language = '',
        private array $features = [],
        private array $fallbackFonts = [],
    ) {}

    public function text(): string
    {
        return $this->text;
    }

    public function font(): FontReference
    {
        return $this->font;
    }

    public function language(): string
    {
        return $this->language;
    }

    /** @return array<string, bool> */
    public function features(): array
    {
        return $this->features;
    }

    /** @return list<FontReference> */
    public function fallbackFonts(): array
    {
        return $this->fallbackFonts;
    }
}
