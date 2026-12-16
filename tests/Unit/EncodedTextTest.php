<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Internal\Text\EncodedText;
use Kalle\Pdf\Internal\Text\FontReference;
use PHPUnit\Framework\TestCase;

final class EncodedTextTest extends TestCase
{
    public function testAnAdjustmentThatTwoDecimalsCannotStateIsNoAdjustment(): void
    {
        // A PDF states an adjustment of the pen with two decimals of a thousandth of the font size.
        self::assertFalse(self::text([-0.004, 0.0])->hasAdjustments());
        self::assertFalse(self::text([], [0.0049, -0.0049])->hasAdjustments());

        self::assertTrue(self::text([0.005])->hasAdjustments());
        self::assertTrue(self::text([], [-0.005])->hasAdjustments());
    }

    /**
     * @param null|list<float> $kerning
     * @param null|list<float> $offsets
     */
    private static function text(?array $kerning = null, ?array $offsets = null): EncodedText
    {
        return new EncodedText(FontReference::helvetica(), 'AB', [0x41, 0x42], 1, false, null, $kerning, $offsets);
    }
}
