<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Color;
use Kalle\Pdf\Exception\ValidationException;
use PHPUnit\Framework\TestCase;

final class ColorTest extends TestCase
{
    public function testRgbColorExposesChannels(): void
    {
        $color = Color::rgb(220, 20, 60);

        self::assertSame(220, $color->red());
        self::assertSame(20, $color->green());
        self::assertSame(60, $color->blue());
    }

    public function testRgbColorRejectsOutOfRangeChannels(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Red channel must be between 0 and 255.');

        Color::rgb(256, 20, 60);
    }
}
