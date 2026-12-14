<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\Padding;
use PHPUnit\Framework\TestCase;

final class PaddingTest extends TestCase
{
    public function testUniformPaddingProducesExpectedInsets(): void
    {
        $padding = Padding::uniform(10.0);

        self::assertSame(10.0, $padding->top());
        self::assertSame(10.0, $padding->right());
        self::assertSame(10.0, $padding->bottom());
        self::assertSame(10.0, $padding->left());
        self::assertSame(20.0, $padding->horizontal());
        self::assertSame(20.0, $padding->vertical());
    }

    public function testExplicitPaddingProducesExpectedInsets(): void
    {
        $padding = Padding::of(4.0, 6.0, 8.0, 10.0);

        self::assertSame(4.0, $padding->top());
        self::assertSame(6.0, $padding->right());
        self::assertSame(8.0, $padding->bottom());
        self::assertSame(10.0, $padding->left());
    }

    public function testPaddingRejectsNegativeInsets(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Padding must be a non-negative finite number in PDF points.');

        Padding::uniform(-1.0);
    }
}
