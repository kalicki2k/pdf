<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Exception\ValidationException;

/**
 * RGB color value in 8-bit channels.
 */
final readonly class Color
{
    private function __construct(
        private int $red,
        private int $green,
        private int $blue
    ) {}

    /**
     * @throws ValidationException
     */
    public static function rgb(int $red, int $green, int $blue): self
    {
        self::assertChannel($red, 'Red');
        self::assertChannel($green, 'Green');
        self::assertChannel($blue, 'Blue');

        return new self($red, $green, $blue);
    }

    public function red(): int
    {
        return $this->red;
    }

    public function green(): int
    {
        return $this->green;
    }

    public function blue(): int
    {
        return $this->blue;
    }

    /**
     * @throws ValidationException
     */
    private static function assertChannel(int $value, string $name): void
    {
        if ($value < 0 || $value > 255) {
            throw new ValidationException(sprintf('%s channel must be between 0 and 255.', $name));
        }
    }
}
