<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

/**
 * Text that is encoded for exactly one font.
 */
final readonly class EncodedText
{
    /**
     * @param list<int> $codePoints the code points of the segment in text order
     * @param null|list<list<int>> $codePointsByCodeUnit the code points each code unit stands for; a ligature stands for several
     * @param null|list<int> $kerning change of the advance after each code unit, per 1000 em
     * @param null|list<int> $offsets horizontal shift before each code unit, per 1000 em
     */
    public function __construct(
        private FontReference $font,
        private string $bytes,
        private array $codePoints,
        private int $codeUnitByteLength = 1,
        private bool $hexEncoded = false,
        private ?array $codePointsByCodeUnit = null,
        private ?array $kerning = null,
        private ?array $offsets = null
    ) {}

    public function font(): FontReference
    {
        return $this->font;
    }

    public function bytes(): string
    {
        return $this->bytes;
    }

    /**
     * @return list<int>
     */
    public function codePoints(): array
    {
        return $this->codePoints;
    }

    /**
     * @return list<list<int>>
     */
    public function codePointsByCodeUnit(): array
    {
        return $this->codePointsByCodeUnit ?? array_map(static fn (int $codePoint): array => [$codePoint], $this->codePoints);
    }

    /**
     * @return list<int>
     */
    public function kerning(): array
    {
        return $this->kerning ?? [];
    }

    /**
     * @return list<int>
     */
    public function offsets(): array
    {
        return $this->offsets ?? [];
    }

    /**
     * Whether the glyphs of the segment do not simply follow their advance widths one after the other.
     */
    public function hasAdjustments(): bool
    {
        foreach ($this->kerning() as $kerning) {
            if ($kerning !== 0) {
                return true;
            }
        }

        foreach ($this->offsets() as $offset) {
            if ($offset !== 0) {
                return true;
            }
        }

        return false;
    }

    public function codeUnitByteLength(): int
    {
        return $this->codeUnitByteLength;
    }

    public function isHexEncoded(): bool
    {
        return $this->hexEncoded;
    }

    /**
     * @return list<int>
     */
    public function codeUnits(): array
    {
        if ($this->bytes === '') {
            return [];
        }

        $units = [];
        $length = strlen($this->bytes);

        for ($offset = 0; $offset < $length; $offset += $this->codeUnitByteLength) {
            $chunk = substr($this->bytes, $offset, $this->codeUnitByteLength);
            $value = 0;

            foreach (str_split($chunk) as $byte) {
                $value = ($value << 8) | ord($byte);
            }

            $units[] = $value;
        }

        return $units;
    }
}
