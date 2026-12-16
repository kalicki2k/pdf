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
     * @param null|list<float> $kerning change of the advance after each code unit, per 1000 em, not rounded
     * @param null|list<float> $offsets horizontal shift before each code unit, per 1000 em, not rounded
     * @param list<int> $textEnds for each code unit the offset in the text up to which it belongs: the text up to this offset shows the unit, and a shorter one does not
     */
    public function __construct(
        private FontReference $font,
        private string $bytes,
        private array $codePoints,
        private int $codeUnitByteLength = 1,
        private bool $hexEncoded = false,
        private ?array $codePointsByCodeUnit = null,
        private ?array $kerning = null,
        private ?array $offsets = null,
        private array $textEnds = [],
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
     * @return list<float>
     */
    public function kerning(): array
    {
        return $this->kerning ?? [];
    }

    /**
     * @return list<float>
     */
    public function offsets(): array
    {
        return $this->offsets ?? [];
    }

    /**
     * The offset in the text up to which each code unit belongs: the text up to this offset shows the unit,
     * and a shorter one does not. A unit that shows no character of its own belongs to the text up to the end
     * of the unit before it.
     *
     * @return list<int>
     */
    public function textEnds(): array
    {
        return $this->textEnds;
    }

    /**
     * Whether the glyphs of the segment do not simply follow their advance widths one after the other. An
     * adjustment that a PDF states with two decimals does not count when it is smaller than half a hundredth.
     */
    public function hasAdjustments(): bool
    {
        foreach ([...$this->kerning(), ...$this->offsets()] as $adjustment) {
            if (abs($adjustment) >= 0.005) {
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
