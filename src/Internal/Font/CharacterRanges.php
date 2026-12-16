<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\Exception\ValidationException;

/**
 * The characters a font shows, as the `unicode-range` of a CSS `@font-face` rule limits a font file: code point
 * ranges, which may leave gaps and may overlap. A character outside them is not taken from the font, neither
 * as it is nor decomposed into parts that lie inside them.
 */
final readonly class CharacterRanges
{
    /**
     * @param list<array{0: int, 1: int}> $ranges
     */
    private function __construct(
        private array $ranges,
        private string $key,
    ) {}

    /**
     * @param array<array-key, mixed> $ranges the code points the font shows, as [from, to] pairs
     *
     * @throws ValidationException
     */
    public static function of(array $ranges): self
    {
        if (!array_is_list($ranges) || $ranges === []) {
            throw new ValidationException('Character ranges must be a list of [from, to] pairs of code points.');
        }

        $validated = [];

        foreach ($ranges as $range) {
            if (!is_array($range) || !array_is_list($range) || count($range) !== 2) {
                throw new ValidationException('A character range is a pair of code points [from, to].');
            }

            [$from, $to] = $range;

            if (!is_int($from) || !is_int($to) || $from < 0 || $from > $to || $to > 0x10FFFF) {
                throw new ValidationException('A character range runs from a code point to one not behind it, both from 0 to U+10FFFF.');
            }

            $validated[] = [$from, $to];
        }

        return new self($validated, substr(hash('sha256', json_encode($validated, JSON_THROW_ON_ERROR)), 0, 16));
    }

    public function contains(int $codePoint): bool
    {
        foreach ($this->ranges as [$from, $to]) {
            if ($from <= $codePoint && $codePoint <= $to) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tells registrations of the same file apart: the file shows different characters under other ranges.
     */
    public function key(): string
    {
        return $this->key;
    }
}
