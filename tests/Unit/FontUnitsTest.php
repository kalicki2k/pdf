<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Internal\Font\FontUnits;
use PHPUnit\Framework\TestCase;

final class FontUnitsTest extends TestCase
{
    public function testFontUnitsBecomeThousandthsOfTheFontSize(): void
    {
        self::assertSame(500, FontUnits::toThousandths(500, 1000));
        self::assertSame(73, FontUnits::toThousandths(150, 2048));
        self::assertSame(3, FontUnits::toThousandths(7, 2048));
    }

    public function testHalfAThousandthRoundsUp(): void
    {
        self::assertSame(1, FontUnits::toThousandths(1, 2000));
        self::assertSame(0, FontUnits::toThousandths(-1, 2000));
        self::assertSame(667, FontUnits::toThousandths(2, 3));
        self::assertSame(-667, FontUnits::toThousandths(-2, 3));
    }

    public function testTheExactThousandthsAreNotRounded(): void
    {
        self::assertSame(500.0, FontUnits::inThousandths(500, 1000));
        self::assertSame(73.2421875, FontUnits::inThousandths(150, 2048));
        self::assertSame(-0.5, FontUnits::inThousandths(-1, 2000));
    }
}
