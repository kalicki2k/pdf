<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\PageSize;
use PHPUnit\Framework\TestCase;

final class PageSizeTest extends TestCase
{
    public function testA4FactoryCreatesExpectedDimensions(): void
    {
        $pageSize = PageSize::A4();

        self::assertSame(595.28, $pageSize->width());
        self::assertSame(841.89, $pageSize->height());
    }

    public function testConstructorRejectsNonPositiveWidth(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Page width must be a positive finite number in PDF points.');

        new PageSize(0.0, 500.0);
    }

    public function testConstructorRejectsNonPositiveHeight(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Page height must be a positive finite number in PDF points.');

        new PageSize(500.0, -1.0);
    }
}
