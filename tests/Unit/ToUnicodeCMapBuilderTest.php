<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Internal\Text\FontTextUsage;
use Kalle\Pdf\Internal\Text\ToUnicodeCMapBuilder;
use PHPUnit\Framework\TestCase;

final class ToUnicodeCMapBuilderTest extends TestCase
{
    public function testBuildProducesDeterministicWinAnsiMapForHelvetica(): void
    {
        $builder = new ToUnicodeCMapBuilder();
        $usage = new FontTextUsage([0x41 => 0x0041, 0x80 => 0x20AC, 0x8C => 0x0152], 1);

        $cmap = $builder->build($usage);

        self::assertSame($cmap, $builder->build($usage));
        self::assertStringContainsString('/CMapName /Adobe-Identity-UCS def', $cmap);
        self::assertStringContainsString('<41> <0041>', $cmap);
        self::assertStringContainsString('<80> <20AC>', $cmap);
        self::assertStringContainsString('<8C> <0152>', $cmap);
    }

    public function testBuildSupportsTwoByteGlyphCodesForEmbeddedUnicodeFonts(): void
    {
        $builder = new ToUnicodeCMapBuilder();
        $usage = new FontTextUsage([0x0123 => 0x0141, 0x0456 => 0x03A9], 2);

        $cmap = $builder->build($usage);

        self::assertSame($cmap, $builder->build($usage));
        self::assertStringContainsString('<0123> <0141>', $cmap);
        self::assertStringContainsString('<0456> <03A9>', $cmap);
    }
}
