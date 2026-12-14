<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

use Kalle\Pdf\Internal\Font\FontAssetReference;
use Kalle\Pdf\Internal\Writer\BaseFont;
use LogicException;

final readonly class FontReference
{
    private function __construct(
        private string $key,
        private ?BaseFont $baseFont = null,
        private ?FontAssetReference $embeddedFont = null
    ) {}

    public static function builtIn(BaseFont $baseFont): self
    {
        return new self('base:' . $baseFont->value, $baseFont);
    }

    public static function embedded(FontAssetReference $embeddedFont): self
    {
        return new self('ttf:' . $embeddedFont->key(), null, $embeddedFont);
    }

    public static function helvetica(): self
    {
        return self::builtIn(BaseFont::Helvetica);
    }

    public function key(): string
    {
        return $this->key;
    }

    public function isBuiltIn(): bool
    {
        return $this->baseFont !== null;
    }

    public function isEmbedded(): bool
    {
        return $this->embeddedFont !== null;
    }

    public function baseFont(): BaseFont
    {
        if ($this->baseFont === null) {
            throw new LogicException(sprintf('Font "%s" is not a built-in base font.', $this->key));
        }

        return $this->baseFont;
    }

    public function embeddedFont(): FontAssetReference
    {
        if ($this->embeddedFont === null) {
            throw new LogicException(sprintf('Font "%s" is not an embedded font reference.', $this->key));
        }

        return $this->embeddedFont;
    }
}
