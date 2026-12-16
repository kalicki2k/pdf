<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Internal\Image\RowDeflater;
use Kalle\Pdf\Tests\Support\PdfImageStreams;
use PHPUnit\Framework\TestCase;

final class RowDeflaterTest extends TestCase
{
    public function testRowsThatDifferLittleFromTheRowAboveAreStoredAsTheirDifference(): void
    {
        // A photograph: every row is the one above with a little added.
        $rows = [];

        for ($y = 0; $y < 40; ++$y) {
            $row = '';

            for ($x = 0; $x < 200; ++$x) {
                $row .= chr(($x * 3 + $y * 2) & 0xFF) . chr(($x * 2 + $y * 5) & 0xFF) . chr(($x * 7 + $y) & 0xFF);
            }

            $rows[] = $row;
        }

        [$stream, $hasFilterTypes] = self::deflate($rows);

        // Every row carries the filter type of the difference, and the stream is far smaller than the rows as they are.
        $inflated = PdfImageStreams::inflate($stream);

        self::assertTrue($hasFilterTypes);
        self::assertSame(array_fill(0, 40, "\2"), array_map(static fn (int $y): string => $inflated[$y * 601], range(0, 39)));
        self::assertSame(implode('', $rows), PdfImageStreams::unpredict($inflated, 600));
        self::assertLessThan(strlen(self::plain($rows)) / 4, strlen($stream));
    }

    public function testAStreamThatTheDifferenceDoesNotMakeSmallerStaysAsItIs(): void
    {
        // Noise: no row has anything to do with the one above.
        $rows = array_map(static fn (int $index): string => hash('sha256', (string) $index, true) . hash('sha256', $index . 'b', true), range(1, 40));

        [$stream, $hasFilterTypes] = self::deflate($rows);

        self::assertFalse($hasFilterTypes);
        self::assertSame(implode('', $rows), PdfImageStreams::inflate($stream));
    }

    public function testARowAloneIsTakenAsItIs(): void
    {
        [$stream, $hasFilterTypes] = self::deflate([str_repeat("\x80", 300) . 'Kalle']);

        // The first row has zeros above it, so the filter would only add its type to it.
        self::assertFalse($hasFilterTypes);
        self::assertSame(str_repeat("\x80", 300) . 'Kalle', PdfImageStreams::inflate($stream));
    }

    /**
     * @param list<string> $rows
     * @return array{string, bool}
     */
    private static function deflate(array $rows): array
    {
        $deflater = new RowDeflater();

        foreach ($rows as $row) {
            $deflater->add($row);
        }

        return $deflater->finish();
    }

    /**
     * The rows as they are, deflated in one piece.
     *
     * @param list<string> $rows
     */
    private static function plain(array $rows): string
    {
        return (string) gzcompress(implode('', $rows));
    }
}
