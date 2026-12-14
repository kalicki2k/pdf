<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Image;

use DeflateContext;
use InflateContext;
use Kalle\Pdf\Exception\InvalidImageException;
use LogicException;
use RuntimeException;

/**
 * Decodes the PNG variants that PDF cannot read directly from the PNG filter stream:
 * interlaced rows and pixels carrying alpha. Alpha becomes a separate 8-bit soft mask.
 */
final class PngImageDecoder
{
    /** @var array<int, array{0: int, 1: int, 2: int, 3: int}> */
    private const array ADAM7_PASSES = [
        [0, 0, 8, 8],
        [4, 0, 8, 8],
        [0, 4, 4, 8],
        [2, 0, 4, 4],
        [0, 2, 2, 4],
        [1, 0, 2, 2],
        [0, 1, 1, 2],
    ];

    private const int INFLATE_CHUNK_SIZE = 8192;

    private const string TRANSPARENT = "\0";

    private const string OPAQUE = "\xFF";

    private readonly int $bitsPerPixel;
    private readonly int $rowBytes;
    private readonly int $channelBytes;
    private readonly InflateContext $inflater;

    /** @var list<int> */
    private array $transparentSamples = [];

    private string $paletteAlpha = '';
    private string $transparentSample = '';
    private string $idat = '';
    private int $idatOffset = 0;
    private string $pending = '';
    private int $pendingOffset = 0;

    /**
     * @param array{width: int, height: int, bitDepth: int, colorType: 0|2|3|4|6, interlace: 0|1, channels: int} $header
     */
    public function __construct(
        private readonly string $path,
        private readonly string $key,
        private readonly array $header,
        private readonly ?string $palette,
        private readonly ?string $transparency,
    ) {
        $this->bitsPerPixel = $header['bitDepth'] * $header['channels'];
        $this->rowBytes = intdiv($header['width'] * $this->bitsPerPixel + 7, 8);
        $this->channelBytes = $header['bitDepth'] === 16 ? 2 : 1;
        $this->inflater = self::startInflating();

        if ($header['colorType'] === 3) {
            $this->paletteAlpha = str_pad((string) $transparency, intdiv(strlen((string) $palette), 3), self::OPAQUE);
        } elseif ($transparency !== null) {
            for ($offset = 0; $offset + 1 < strlen($transparency); $offset += 2) {
                $this->transparentSamples[] = (ord($transparency[$offset]) << 8) | ord($transparency[$offset + 1]);
            }

            if ($header['bitDepth'] === 8) {
                $this->transparentSamples = array_map(static fn (int $sample): int => $sample & 0xFF, $this->transparentSamples);
            }

            $this->transparentSample = pack($header['bitDepth'] === 16 ? 'n*' : 'C*', ...$this->transparentSamples);
        }
    }

    public function decode(string $idat): PdfImage
    {
        $colorType = $this->header['colorType'];
        $hasAlphaChannel = $colorType === 4 || $colorType === 6;
        $hasTransparency = $this->transparency !== null;
        $colorIsDecoded = $hasAlphaChannel || $this->header['interlace'] === 1;

        [$colorData, $maskData] = $this->compressRows($idat, $colorIsDecoded, $hasAlphaChannel || $hasTransparency);

        $colorBits = $hasAlphaChannel && $this->header['bitDepth'] < 8 ? 8 : $this->header['bitDepth'];

        return new PdfImage(
            $this->key,
            $this->path,
            $colorIsDecoded ? $colorData : $idat,
            $this->header['width'],
            $this->header['height'],
            $colorBits,
            $colorType === 0 || $colorType === 4 ? '/DeviceGray' : '/DeviceRGB',
            '/FlateDecode',
            new ImageDecodeParameters(
                15,
                $colorType === 2 || $colorType === 6 ? 3 : 1,
                $colorBits,
                $this->header['width']
            ),
            $colorType === 3 ? $this->palette : null,
            $maskData === null ? null : new PdfImage(
                $this->key . '-soft-mask',
                $this->path,
                $maskData,
                $this->header['width'],
                $this->header['height'],
                8,
                '/DeviceGray',
                '/FlateDecode'
            )
        );
    }

    /**
     * @return array{string, ?string} deflate-compressed PNG predictor color rows and optional 8-bit soft-mask rows
     */
    private function compressRows(string $idat, bool $colorIsDecoded, bool $hasMask): array
    {
        $colorDeflater = $colorIsDecoded ? self::startDeflating() : null;
        $maskDeflater = $hasMask ? self::startDeflating() : null;
        $colorData = '';
        $maskData = '';

        $this->forEachImageRow($idat, function (string $row) use ($colorDeflater, $maskDeflater, &$colorData, &$maskData): void {
            if ($colorDeflater === null && $maskDeflater === null) {
                return;
            }

            [$colorRow, $alphaRow] = $this->splitRow($row);

            if ($colorDeflater !== null) {
                $colorData .= self::compress($colorDeflater, "\0" . $colorRow);
            }

            if ($maskDeflater !== null && $alphaRow !== null) {
                $maskData .= self::compress($maskDeflater, $alphaRow);
            }
        });

        return [
            $colorDeflater === null ? '' : $colorData . self::compress($colorDeflater, '', ZLIB_FINISH),
            $maskDeflater === null ? null : $maskData . self::compress($maskDeflater, '', ZLIB_FINISH),
        ];
    }

    /**
     * @param callable(string): void $consumeRow receives the unfiltered packed sample rows from top to bottom
     */
    private function forEachImageRow(string $idat, callable $consumeRow): void
    {
        $this->idat = $idat;

        if ($this->header['interlace'] === 0) {
            $previousRow = str_repeat("\0", $this->rowBytes);

            for ($y = 0; $y < $this->header['height']; $y++) {
                $row = $this->unfilter($this->nextFilteredRow($this->rowBytes), $previousRow);
                $previousRow = $row;
                $consumeRow($row);
            }

            return;
        }

        $packed = str_repeat("\0", $this->rowBytes * $this->header['height']);

        foreach (self::ADAM7_PASSES as [$xStart, $yStart, $xStep, $yStep]) {
            $passWidth = intdiv($this->header['width'] - $xStart + $xStep - 1, $xStep);
            $passHeight = intdiv($this->header['height'] - $yStart + $yStep - 1, $yStep);

            if ($passWidth <= 0 || $passHeight <= 0) {
                continue;
            }

            $passRowBytes = intdiv($passWidth * $this->bitsPerPixel + 7, 8);
            $previousRow = str_repeat("\0", $passRowBytes);
            $y = $yStart;

            for ($passRow = 0; $passRow < $passHeight; $passRow++) {
                $row = $this->unfilter($this->nextFilteredRow($passRowBytes), $previousRow);
                $previousRow = $row;
                $this->scatterPassRow($row, $packed, $y * $this->rowBytes, $xStart, $xStep, $passWidth);
                $y += $yStep;
            }
        }

        for ($y = 0; $y < $this->header['height']; $y++) {
            $consumeRow(substr($packed, $y * $this->rowBytes, $this->rowBytes));
        }
    }

    private function nextFilteredRow(int $rowBytes): string
    {
        $needed = $rowBytes + 1;

        while (strlen($this->pending) - $this->pendingOffset < $needed) {
            $chunk = substr($this->idat, $this->idatOffset, self::INFLATE_CHUNK_SIZE);

            if ($chunk === '') {
                throw new InvalidImageException(sprintf('PNG image data is truncated: %s', $this->path));
            }

            // A broken zlib stream warns before returning false; the image exception below is the real answer.
            $inflated = @inflate_add($this->inflater, $chunk);

            if ($inflated === false) {
                throw new InvalidImageException(sprintf('PNG image data is corrupt: %s', $this->path));
            }

            $this->idatOffset += strlen($chunk);
            $this->pending = substr($this->pending, $this->pendingOffset) . $inflated;
            $this->pendingOffset = 0;
        }

        $row = substr($this->pending, $this->pendingOffset, $needed);
        $this->pendingOffset += $needed;

        return $row;
    }

    private function unfilter(string $row, string $previousRow): string
    {
        $filterType = ord($row[0]);
        $bytes = substr($row, 1);
        $bytesPerPixel = intdiv($this->bitsPerPixel + 7, 8);

        return match ($filterType) {
            0 => $bytes,
            1 => self::unfilterSub($bytes, $bytesPerPixel),
            2 => self::unfilterUp($bytes, $previousRow),
            3 => self::unfilterAverage($bytes, $previousRow, $bytesPerPixel),
            4 => self::unfilterPaeth($bytes, $previousRow, $bytesPerPixel),
            default => throw new InvalidImageException(sprintf('PNG row filter type %d is invalid.', $filterType)),
        };
    }

    private static function unfilterSub(string $bytes, int $bytesPerPixel): string
    {
        $values = self::unsignedBytes($bytes);

        for ($i = $bytesPerPixel + 1; $i <= count($values); $i++) {
            $values[$i] = ($values[$i] + $values[$i - $bytesPerPixel]) & 0xFF;
        }

        return pack('C*', ...$values);
    }

    private static function unfilterUp(string $bytes, string $previousRow): string
    {
        $values = self::unsignedBytes($bytes);
        $above = self::unsignedBytes($previousRow);

        for ($i = 1; $i <= count($values); $i++) {
            $values[$i] = ($values[$i] + $above[$i]) & 0xFF;
        }

        return pack('C*', ...$values);
    }

    private static function unfilterAverage(string $bytes, string $previousRow, int $bytesPerPixel): string
    {
        $values = self::unsignedBytes($bytes);
        $above = self::unsignedBytes($previousRow);

        for ($i = 1; $i <= $bytesPerPixel; $i++) {
            $values[$i] = ($values[$i] + ($above[$i] >> 1)) & 0xFF;
        }

        for ($i = $bytesPerPixel + 1; $i <= count($values); $i++) {
            $values[$i] = ($values[$i] + (($values[$i - $bytesPerPixel] + $above[$i]) >> 1)) & 0xFF;
        }

        return pack('C*', ...$values);
    }

    private static function unfilterPaeth(string $bytes, string $previousRow, int $bytesPerPixel): string
    {
        $values = self::unsignedBytes($bytes);
        $above = self::unsignedBytes($previousRow);

        for ($i = 1; $i <= $bytesPerPixel; $i++) {
            $values[$i] = ($values[$i] + $above[$i]) & 0xFF;
        }

        for ($i = $bytesPerPixel + 1; $i <= count($values); $i++) {
            $left = $values[$i - $bytesPerPixel];
            $up = $above[$i];
            $upperLeft = $above[$i - $bytesPerPixel];
            $distance = $left + $up - $upperLeft;
            $toLeft = abs($distance - $left);
            $toUp = abs($distance - $up);
            $ToUpperLeft = abs($distance - $upperLeft);

            $values[$i] = ($values[$i]
                + ($toLeft <= $toUp && $toLeft <= $ToUpperLeft ? $left : ($toUp <= $ToUpperLeft ? $up : $upperLeft))) & 0xFF;
        }

        return pack('C*', ...$values);
    }

    private function scatterPassRow(string $row, string &$packed, int $rowOffset, int $xStart, int $xStep, int $passWidth): void
    {
        if ($this->bitsPerPixel % 8 === 0) {
            $bytesPerPixel = intdiv($this->bitsPerPixel, 8);

            for ($i = 0, $x = $xStart; $i < $passWidth; $i++, $x += $xStep) {
                for ($byte = 0; $byte < $bytesPerPixel; $byte++) {
                    $packed[$rowOffset + $x * $bytesPerPixel + $byte] = $row[$i * $bytesPerPixel + $byte];
                }
            }

            return;
        }

        for ($i = 0, $x = $xStart; $i < $passWidth; $i++, $x += $xStep) {
            self::writeBits(
                $packed,
                $rowOffset * 8 + $x * $this->bitsPerPixel,
                $this->bitsPerPixel,
                self::readBits($row, $i * $this->bitsPerPixel, $this->bitsPerPixel)
            );
        }
    }

    /**
     * @return array{string, ?string} the color samples of the row and their 8-bit alpha
     */
    private function splitRow(string $row): array
    {
        $colorType = $this->header['colorType'];

        if ($colorType === 4 || $colorType === 6) {
            return $this->header['bitDepth'] >= 8
                ? $this->splitAlphaChannel($row, $colorType === 6 ? 3 : 1)
                : $this->expandSubByteAlpha($row);
        }

        if ($this->transparency === null) {
            return [$row, null];
        }

        return [$row, $colorType === 3 ? $this->paletteAlphaRow($row) : $this->transparencyAlphaRow($row)];
    }

    /** @return array{string, string} */
    private function splitAlphaChannel(string $row, int $colorChannels): array
    {
        $colorBytes = $colorChannels * $this->channelBytes;
        $pixelBytes = ($colorChannels + 1) * $this->channelBytes;
        $color = '';
        $alpha = '';

        for ($offset = 0; $offset < strlen($row); $offset += $pixelBytes) {
            $color .= substr($row, $offset, $colorBytes);

            // 16-bit samples are big-endian, so the first alpha byte is the one an 8-bit mask keeps.
            $alpha .= $row[$offset + $colorBytes];
        }

        return [$color, $alpha];
    }

    /** @return array{string, string} */
    private function expandSubByteAlpha(string $row): array
    {
        $scale = intdiv(255, (1 << $this->header['bitDepth']) - 1);
        $samples = self::unpackSubByteSamples($row, $this->header['bitDepth'], $this->header['width'] * 2);
        $color = '';
        $alpha = '';

        for ($i = 0; $i < count($samples); $i += 2) {
            $color .= chr(($samples[$i] * $scale) & 0xFF);
            $alpha .= chr(($samples[$i + 1] * $scale) & 0xFF);
        }

        return [$color, $alpha];
    }

    private function transparencyAlphaRow(string $row): string
    {
        if ($this->header['bitDepth'] >= 8) {
            $sampleLength = intdiv($this->header['bitDepth'], 8) * $this->header['channels'];
            $alpha = '';

            for ($offset = 0; $offset < strlen($row); $offset += $sampleLength) {
                $alpha .= substr($row, $offset, $sampleLength) === $this->transparentSample
                    ? self::TRANSPARENT
                    : self::OPAQUE;
            }

            return $alpha;
        }

        $transparent = $this->transparentSamples[0] ?? null;
        $alpha = '';

        foreach (self::unpackSubByteSamples($row, $this->header['bitDepth'], $this->header['width']) as $sample) {
            $alpha .= $sample === $transparent ? self::TRANSPARENT : self::OPAQUE;
        }

        return $alpha;
    }

    private function paletteAlphaRow(string $row): string
    {
        $indices = $this->header['bitDepth'] === 8
            ? self::unsignedBytes($row)
            : self::unpackSubByteSamples($row, $this->header['bitDepth'], $this->header['width']);
        $alpha = '';

        foreach ($indices as $index) {
            if ($index >= strlen($this->paletteAlpha)) {
                throw new InvalidImageException(sprintf('PNG palette index %d is out of range: %s', $index, $this->path));
            }

            $alpha .= $this->paletteAlpha[$index];
        }

        return $alpha;
    }

    /** @return list<int> */
    private static function unpackSubByteSamples(string $row, int $bitDepth, int $count): array
    {
        $samples = [];
        $samplesPerByte = intdiv(8, $bitDepth);
        $mask = (1 << $bitDepth) - 1;

        for ($index = 0; $index < $count; $index++) {
            $shift = 8 - $bitDepth * (($index % $samplesPerByte) + 1);
            $samples[] = (ord($row[intdiv($index, $samplesPerByte)]) >> $shift) & $mask;
        }

        return $samples;
    }

    private static function readBits(string $data, int $bitOffset, int $count): int
    {
        $value = 0;

        for ($i = 0; $i < $count; $i++) {
            $bit = $bitOffset + $i;
            $value = ($value << 1) | ((ord($data[intdiv($bit, 8)]) >> (7 - ($bit % 8))) & 1);
        }

        return $value;
    }

    private static function writeBits(string &$data, int $bitOffset, int $count, int $value): void
    {
        for ($i = 0; $i < $count; $i++) {
            $bit = $bitOffset + $i;
            $byteOffset = intdiv($bit, 8);
            $mask = 1 << (7 - ($bit % 8));
            $byte = ord($data[$byteOffset]);

            $data[$byteOffset] = chr((
                (($value >> ($count - 1 - $i)) & 1) === 1 ? $byte | $mask : $byte & (0xFF - $mask)
            ) & 0xFF);
        }
    }

    /** @return array<int, int> */
    private static function unsignedBytes(string $bytes): array
    {
        /** @var array<int, int>|false $values */
        $values = unpack('C*', $bytes);

        if ($values === false) {
            throw new LogicException('Unable to unpack PNG row bytes.');
        }

        return $values;
    }

    private static function startInflating(): InflateContext
    {
        $inflater = inflate_init(ZLIB_ENCODING_DEFLATE);

        if ($inflater === false) {
            throw new RuntimeException('Unable to start inflating PNG image data.');
        }

        return $inflater;
    }

    private static function startDeflating(): DeflateContext
    {
        $deflater = deflate_init(ZLIB_ENCODING_DEFLATE);

        if ($deflater === false) {
            throw new RuntimeException('Unable to start compressing PNG image data.');
        }

        return $deflater;
    }

    private static function compress(DeflateContext $deflater, string $data, int $flushMode = ZLIB_NO_FLUSH): string
    {
        $compressed = @deflate_add($deflater, $data, $flushMode);

        if ($compressed === false) {
            throw new RuntimeException('Unable to compress decoded PNG image data.');
        }

        return $compressed;
    }
}
