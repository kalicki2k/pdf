<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Font;

use Kalle\Pdf\Exception\ValidationException;

/**
 * The values on the axes of a variable font, by tag, which tell the instance of the font that a text is shown
 * with: `['wght' => 700.0, 'opsz' => 12.0]`.
 */
final readonly class VariationAxisValues
{
    /**
     * @param array<string, float> $values by tag
     */
    private function __construct(
        private array $values
    ) {}

    /**
     * @param array<array-key, mixed> $values the value on each axis by tag; an axis that is not named stands at its default
     *
     * @throws ValidationException
     */
    public static function of(array $values): self
    {
        $validated = [];

        foreach ($values as $tag => $value) {
            // A tag of four digits is a number to PHP, but names an axis all the same.
            if (is_int($tag) && $tag >= 1000 && $tag <= 9999) {
                $tag = (string) $tag;
            }

            if (!is_string($tag) || strlen($tag) !== 4) {
                throw new ValidationException('A variation axis is named by its tag of four characters, such as "wght".');
            }

            if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value)) {
                throw new ValidationException(sprintf('The value on the variation axis "%s" must be a finite number.', $tag));
            }

            $validated[$tag] = (float) $value;
        }

        ksort($validated);

        return new self($validated);
    }

    /**
     * Values that come from a font and need no check.
     *
     * @param array<string, float> $values by tag
     */
    public static function ofValues(array $values): self
    {
        ksort($values);

        return new self($values);
    }

    /**
     * @return array<string, float>
     */
    public function values(): array
    {
        return $this->values;
    }

    public function key(): string
    {
        return json_encode($this->values, JSON_THROW_ON_ERROR);
    }
}
