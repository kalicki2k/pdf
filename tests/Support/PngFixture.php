<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Support;

use LogicException;
use RuntimeException;

/**
 * Builds small PNG files from plain sample values. Filtering and interlacing are implemented
 * here as the forward reference side of what the decoder under test has to undo.
 */
final class PngFixture
{
    private const string SIGNATURE = "\x89PNG\r\n\x1A\n";

    private const array ADAM7_PASSES = [
        [0, 0, 8, 8],
        [4, 0, 8, 8],
        [0, 4, 4, 8],
        [2, 0, 4, 4],
        [0, 2, 2, 4],
        [1, 0, 2, 2],
        [0, 1, 1, 2],
    ];

    private const array CHANNELS_BY_COLOR_TYPE = [
        0 => 1,
        2 => 3,
        3 => 1,
        4 => 2,
        6 => 4,
    ];

    /**
     * @param list<string> $rows unfiltered packed sample rows from top to bottom
     * @param array{filters?: list<int>, palette?: string, transparency?: string, interlace?: bool, interlaceMethod?: int, idatChunkSize?: int, extraChunks?: array<string, string>, rawIdat?: string} $options
     */
    public static function build(int $width, int $height, int $bitDepth, int $colorType, array $rows, array $options = []): string
    {
        if (!in_array($colorType, [0, 2, 3, 4, 6], true)) {
            throw new LogicException('Unknown PNG color type.');
        }

        $bitsPerPixel = $bitDepth * self::CHANNELS_BY_COLOR_TYPE[$colorType];
        $passes = ($options['interlace'] ?? false) ? self::interlace($width, $height, $bitsPerPixel, $rows) : [$rows];
        $encoded = '';
        $scanline = 0;

        foreach ($passes as $pass) {
            $previousRow = str_repeat("\0", strlen($pass[0] ?? ''));

            foreach ($pass as $row) {
                $encoded .= self::filterRow($row, $previousRow, intdiv($bitsPerPixel + 7, 8), $options['filters'][$scanline] ?? 0);
                $previousRow = $row;
                $scanline++;
            }
        }

        $interlaceMethod = $options['interlaceMethod'] ?? (($options['interlace'] ?? false) ? 1 : 0);
        $chunks = [self::chunk('IHDR', pack('NNCCCCC', $width, $height, $bitDepth, $colorType, 0, 0, $interlaceMethod))];

        foreach ($options['extraChunks'] ?? [] as $type => $data) {
            $chunks[] = self::chunk($type, $data);
        }

        if (isset($options['palette'])) {
            $chunks[] = self::chunk('PLTE', $options['palette']);
        }

        if (isset($options['transparency'])) {
            $chunks[] = self::chunk('tRNS', $options['transparency']);
        }

        $compressed = $options['rawIdat'] ?? gzcompress($encoded, 9);

        if ($compressed === false) {
            throw new RuntimeException('Unable to compress the PNG image data.');
        }

        foreach (str_split($compressed, max(1, $options['idatChunkSize'] ?? PHP_INT_MAX)) as $part) {
            $chunks[] = self::chunk('IDAT', $part);
        }

        $chunks[] = self::chunk('IEND', '');

        return self::SIGNATURE . implode('', $chunks);
    }

    /**
     * @param list<list<int>> $samples sample values per row
     * @return list<string>
     */
    public static function rows8(array $samples): array
    {
        return array_map(static fn (array $row): string => pack('C*', ...$row), $samples);
    }

    /**
     * @param list<list<int>> $samples sample values per row
     * @return list<string>
     */
    public static function rows16(array $samples): array
    {
        return array_map(static fn (array $row): string => pack('n*', ...$row), $samples);
    }

    /**
     * Packs sub-byte samples starting at the first bit of a fresh row.
     *
     * @param list<int> $samples
     */
    public static function packBits(array $samples, int $bitDepth): string
    {
        $packed = '';
        $bitLength = 0;

        foreach ($samples as $sample) {
            self::appendBits($packed, $bitLength, $bitDepth, $sample);
        }

        return $packed;
    }

    /**
     * @param list<string> $rows
     * @return list<list<string>> the packed rows of every non-empty Adam7 pass
     */
    public static function interlace(int $width, int $height, int $bitsPerPixel, array $rows): array
    {
        $passes = [];

        foreach (self::ADAM7_PASSES as [$xStart, $yStart, $xStep, $yStep]) {
            $passWidth = self::ceilDiv($width - $xStart, $xStep);
            $passHeight = self::ceilDiv($height - $yStart, $yStep);

            if ($passWidth <= 0 || $passHeight <= 0) {
                continue;
            }

            $pass = [];

            for ($y = $yStart; $y < $height; $y += $yStep) {
                $line = '';
                $bitLength = 0;

                for ($i = 0; $i < $passWidth; $i++) {
                    $pixelOffset = ($xStart + $i * $xStep) * $bitsPerPixel;
                    self::appendBits($line, $bitLength, $bitsPerPixel, self::readBits($rows[$y], $pixelOffset, $bitsPerPixel));
                }

                $pass[] = $line;
            }

            $passes[] = $pass;
        }

        return $passes;
    }

    public static function idatOf(string $png): string
    {
        $idat = '';
        $offset = strlen(self::SIGNATURE);

        while ($offset + 8 <= strlen($png)) {
            /** @var array{1: int} $length */
            $length = unpack('N', substr($png, $offset, 4));
            $type = substr($png, $offset + 4, 4);

            if ($type === 'IDAT') {
                $idat .= substr($png, $offset + 8, $length[1]);
            }

            $offset += 12 + $length[1];
        }

        return $idat;
    }

    public static function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }

    private static function filterRow(string $row, string $previousRow, int $bytesPerPixel, int $filter): string
    {
        $filtered = '';

        for ($i = 0; $i < strlen($row); $i++) {
            $raw = ord($row[$i]);
            $left = $i >= $bytesPerPixel ? ord($row[$i - $bytesPerPixel]) : 0;
            $up = ord($previousRow[$i]);
            $upperLeft = $i >= $bytesPerPixel ? ord($previousRow[$i - $bytesPerPixel]) : 0;

            $difference = match ($filter) {
                0 => $raw,
                1 => $raw - $left,
                2 => $raw - $up,
                3 => $raw - intdiv($left + $up, 2),
                4 => $raw - self::paeth($left, $up, $upperLeft),
                default => throw new LogicException('Unknown PNG filter type.'),
            };

            $filtered .= chr($difference & 0xFF);
        }

        return chr($filter & 0xFF) . $filtered;
    }

    private static function paeth(int $left, int $up, int $upperLeft): int
    {
        $distance = $left + $up - $upperLeft;
        $toLeft = abs($distance - $left);
        $toUp = abs($distance - $up);
        $ToUpperLeft = abs($distance - $upperLeft);

        if ($toLeft <= $toUp && $toLeft <= $ToUpperLeft) {
            return $left;
        }

        return $toUp <= $ToUpperLeft ? $up : $upperLeft;
    }

    private static function readBits(string $data, int $bitOffset, int $count): int
    {
        $value = 0;

        for ($i = 0; $i < $count; $i++) {
            $value = ($value << 1) | ((ord($data[intdiv($bitOffset + $i, 8)]) >> (7 - (($bitOffset + $i) % 8))) & 1);
        }

        return $value;
    }

    private static function appendBits(string &$data, int &$bitLength, int $count, int $value): void
    {
        for ($i = $count - 1; $i >= 0; $i--) {
            if ($bitLength % 8 === 0) {
                $data .= "\0";
            }

            if ((($value >> $i) & 1) === 1) {
                $last = strlen($data) - 1;
                $data[$last] = chr((ord($data[$last]) | (1 << (7 - ($bitLength % 8)))) & 0xFF);
            }

            $bitLength++;
        }
    }

    private static function ceilDiv(int $dividend, int $divisor): int
    {
        return $dividend <= 0 ? 0 : intdiv($dividend + $divisor - 1, $divisor);
    }
}
