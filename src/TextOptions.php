<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

final readonly class TextOptions
{
    /**
     * @param array<string, bool> $features OpenType features by tag, switched on or off
     * @param list<Font> $fallbackFonts take the characters of the text that its font does not cover
     */
    private function __construct(
        private ?Font $font = null,
        private ?Color $color = null,
        private float $characterSpacing = 0.0,
        private bool $underline = false,
        private bool $strikethrough = false,
        private string $language = '',
        private array $features = [],
        private array $fallbackFonts = [],
    ) {}

    public static function withFont(Font $font): self
    {
        return new self($font, null);
    }

    public static function withColor(Color $color): self
    {
        return new self(null, $color);
    }

    /**
     * Character spacing in PDF points, added between characters and never after the last one.
     *
     * @throws ValidationException
     */
    public static function withCharacterSpacing(float $spacing): self
    {
        self::assertFiniteSpacing($spacing);

        return new self(null, null, $spacing);
    }

    public static function withUnderline(): self
    {
        return new self(null, null, 0.0, true);
    }

    public static function withStrikethrough(): self
    {
        return new self(null, null, 0.0, false, true);
    }

    public static function defaults(): self
    {
        return new self();
    }

    public function andFont(Font $font): self
    {
        return new self($font, $this->color, $this->characterSpacing, $this->underline, $this->strikethrough, $this->language, $this->features, $this->fallbackFonts);
    }

    public function andColor(Color $color): self
    {
        return new self($this->font, $color, $this->characterSpacing, $this->underline, $this->strikethrough, $this->language, $this->features, $this->fallbackFonts);
    }

    /**
     * @throws ValidationException
     */
    public function andCharacterSpacing(float $spacing): self
    {
        self::assertFiniteSpacing($spacing);

        return new self($this->font, $this->color, $spacing, $this->underline, $this->strikethrough, $this->language, $this->features, $this->fallbackFonts);
    }

    public function andUnderline(): self
    {
        return new self($this->font, $this->color, $this->characterSpacing, true, $this->strikethrough, $this->language, $this->features, $this->fallbackFonts);
    }

    public function andStrikethrough(): self
    {
        return new self($this->font, $this->color, $this->characterSpacing, $this->underline, true, $this->language, $this->features, $this->fallbackFonts);
    }

    /**
     * The language of the text as a BCP 47 language tag, such as "de", "pt-BR" or "zh-Hant". A font may hold
     * different forms of its glyphs for different languages, which it lists as language systems of its scripts;
     * the tag selects the one that applies. A text without one takes the default forms of its script.
     *
     * @throws ValidationException
     */
    public function andLanguage(string $language): self
    {
        if (preg_match('/^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*$/', $language) !== 1) {
            throw new ValidationException('Language must be a BCP 47 language tag such as "de" or "pt-BR".');
        }

        return new self($this->font, $this->color, $this->characterSpacing, $this->underline, $this->strikethrough, $language, $this->features, $this->fallbackFonts);
    }

    /**
     * OpenType features of the text by their tag of four characters, switched on or off, such as tabular figures:
     * `['tnum' => true]`. A feature that a layout applies by default, such as `liga`, is switched off with false.
     * What a feature does is up to the font; one that the font does not have changes nothing.
     *
     * @param array<string, bool> $features
     *
     * @throws ValidationException
     */
    public function andOpenTypeFeatures(array $features): self
    {
        foreach ($features as $tag => $on) {
            self::assertFeature($tag, $on);
        }

        return new self($this->font, $this->color, $this->characterSpacing, $this->underline, $this->strikethrough, $this->language, $features, $this->fallbackFonts);
    }

    /**
     * Fonts that take the characters of the text which its font does not cover, in the order given, before the
     * fallback fonts registered on the document. As a browser shapes a text of a font family, each character
     * goes to the first font of the chain that shows it, a character with the marks behind it as one piece,
     * and a character that a font lacks it shows as its parts where it has them. Every font shapes the piece
     * of the text that falls to it on its own, so no ligature and no kerning joins two fonts.
     *
     * @param array<array-key, mixed> $fonts
     *
     * @throws ValidationException
     */
    public function andFallbackFonts(array $fonts): self
    {
        if (!array_is_list($fonts)) {
            throw new ValidationException('Fallback fonts must be a list of fonts.');
        }

        $fallbackFonts = [];

        foreach ($fonts as $font) {
            if (!$font instanceof Font) {
                throw new ValidationException('A fallback font must be registered on a document, see Document::registerFont().');
            }

            $fallbackFonts[] = $font;
        }

        return new self($this->font, $this->color, $this->characterSpacing, $this->underline, $this->strikethrough, $this->language, $this->features, $fallbackFonts);
    }

    public function font(): ?Font
    {
        return $this->font;
    }

    /** @return list<Font> */
    public function fallbackFonts(): array
    {
        return $this->fallbackFonts;
    }

    public function color(): ?Color
    {
        return $this->color;
    }

    public function characterSpacing(): float
    {
        return $this->characterSpacing;
    }

    public function underline(): bool
    {
        return $this->underline;
    }

    public function strikethrough(): bool
    {
        return $this->strikethrough;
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

    /**
     * @throws ValidationException
     */
    private static function assertFeature(mixed $tag, mixed $on): void
    {
        if (!is_string($tag) || strlen($tag) !== 4 || preg_match('/^[ -~]{4}$/', $tag) !== 1) {
            throw new ValidationException('An OpenType feature must be named by a tag of four printable ASCII characters.');
        }

        if (!is_bool($on)) {
            throw new ValidationException('An OpenType feature must be switched on or off with true or false.');
        }
    }

    /**
     * @throws ValidationException
     */
    private static function assertFiniteSpacing(float $spacing): void
    {
        if (!is_finite($spacing)) {
            throw new ValidationException('Character spacing must be a finite number in PDF points.');
        }
    }
}
