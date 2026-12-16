<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

/**
 * The place on the axes of a variable font at which an instance stands, in the numbers each engine of a
 * browser holds it: the shaper works with 2.14 coordinates, the rasterizer with 16.16 ones.
 */
final class VariationLocation
{
    /**
     * @param list<int> $coordinates the place on each axis in 2.14, from −16384 to 16384
     * @param list<int> $fixedCoordinates the place on each axis in 16.16, from −65536 to 65536
     * @param array<string, float> $values the value on each axis that does not stand at its default, in the units of the font, by tag
     * @param array<string, float> $axisValues the value on every axis, in the units of the font, by tag
     */
    public function __construct(
        public readonly array $coordinates,
        public readonly array $fixedCoordinates,
        public readonly array $values = [],
        private readonly array $axisValues = []
    ) {}

    /**
     * The default instance of a font, at which every coordinate is 0 and no condition on the axes moves
     * anything; a font that is not variable stands there all the same.
     */
    public static function atDefaults(): self
    {
        return new self([], []);
    }

    /**
     * The value on an axis in the units of the font, as a browser limits it to the range of the axis; null
     * for an axis the font does not have.
     *
     * @return array<string, float>
     */
    public function axisValues(): array
    {
        return $this->axisValues;
    }

    public function value(string $tag): ?float
    {
        return $this->axisValues[$tag] ?? null;
    }

    /**
     * Whether the instance is the default one of the font, which has no deltas at all.
     */
    public function isDefault(): bool
    {
        return array_all($this->coordinates, static fn (int $coordinate): bool => $coordinate === 0)
            && array_all($this->fixedCoordinates, static fn (int $coordinate): bool => $coordinate === 0);
    }

    /**
     * The location in a string that tells instances apart, empty for the default one.
     */
    public function key(): string
    {
        $parts = [];

        foreach ($this->values as $tag => $value) {
            $parts[] = $tag . '=' . $value;
        }

        return implode(',', $parts);
    }

    /**
     * The axes that do not stand at their default, as they are written into the name of the instance:
     * `_wght700_opsz10.667`, or nothing for the default instance.
     */
    public function suffix(): string
    {
        $suffix = '';

        foreach ($this->values as $tag => $value) {
            $suffix .= '_' . $tag . rtrim(rtrim(sprintf('%.3f', $value), '0'), '.');
        }

        return $suffix;
    }
}
