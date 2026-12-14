<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Text;

/**
 * Text that is encoded for exactly one font.
 */
final readonly class EncodedText
{
    /**
     * @param list<int> $codePoints
     */
    public function __construct(
        private FontReference $font,
        private string $bytes,
        private array $codePoints,
        private int $codeUnitByteLength = 1,
        private bool $hexEncoded = false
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
