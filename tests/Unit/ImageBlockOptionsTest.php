<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Exception\ValidationException;
use Kalle\Pdf\ImageBlockOptions;
use Kalle\Pdf\TextAlignment;
use PHPUnit\Framework\TestCase;

final class ImageBlockOptionsTest extends TestCase
{
    public function testFitToRegionWidthUsesLeftAlignmentByDefault(): void
    {
        $options = ImageBlockOptions::fitToRegionWidth();

        self::assertNull($options->maxHeight());
        self::assertSame(TextAlignment::Left, $options->alignment());
    }

    public function testWithMaxHeightRejectsInvalidValues(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Image block max height must be a positive finite number in PDF points.');

        ImageBlockOptions::fitToRegionWidth()->withMaxHeight(0.0);
    }
}
