<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Image;

use Kalle\Pdf\Exception\InvalidImageException;
use Kalle\Pdf\Exception\UnsupportedImageException;

final class PngImageReader
{
    private const SIGNATURE = "\x89PNG\r\n\x1A\n";

    /** @var array<0|2|3|4|6, list<int>> */
    private const array VALID_BIT_DEPTHS = [
        0 => [1, 2, 4, 8, 16],
        2 => [8, 16],
        3 => [1, 2, 4, 8],
        4 => [1, 2, 4, 8, 16],
        6 => [8, 16],
    ];

    /** @var array<0|2|3|4|6, int> */
    private const array CHANNELS_BY_COLOR_TYPE = [
        0 => 1,
        2 => 3,
        3 => 1,
        4 => 2,
        6 => 4,
    ];

    /**
     * Hands PNGs that PDF can read as a PNG filter stream straight through and decodes the
     * rest: interlaced rows and pixels carrying alpha.
     */
    public static function fromBinary(string $path, string $data): PdfImage
    {
        if (!str_starts_with($data, self::SIGNATURE)) {
            throw new UnsupportedImageException(
                sprintf('Only PNG images are supported in this reader. Unsupported file: %s', $path)
            );
        }

        $length = strlen($data);
        $offset = strlen(self::SIGNATURE);
        $header = null;
        $palette = null;
        $transparency = null;
        $idatParts = [];
        $seenIend = false;

        while ($offset + 8 <= $length) {
            $chunkLength = self::readUInt32($data, $offset);
            $offset += 4;
            $chunkType = substr($data, $offset, 4);
            $offset += 4;

            if ($offset + $chunkLength + 4 > $length) {
                throw new InvalidImageException(sprintf('PNG chunk data is truncated: %s', $path));
            }

            $chunkData = substr($data, $offset, $chunkLength);
            $offset += $chunkLength;
            $offset += 4;

            switch ($chunkType) {
                case 'IHDR':
                    if ($header !== null) {
                        throw new InvalidImageException(sprintf('PNG contains multiple IHDR chunks: %s', $path));
                    }

                    $header = self::parseHeader($chunkData, $path);
                    break;

                case 'IDAT':
                    if ($header === null) {
                        throw new InvalidImageException(sprintf('PNG image data appears before IHDR: %s', $path));
                    }

                    $idatParts[] = $chunkData;
                    break;

                case 'IEND':
                    $seenIend = true;
                    break 2;

                case 'acTL':
                case 'fcTL':
                case 'fdAT':
                    throw new UnsupportedImageException(
                        sprintf('Animated PNG is not supported in this alpha. Unsupported file: %s', $path)
                    );

                case 'PLTE':
                case 'tRNS':
                    if ($idatParts !== []) {
                        throw new InvalidImageException(
                            sprintf('PNG %s chunk appears after image data: %s', $chunkType, $path)
                        );
                    }

                    if ($chunkType === 'PLTE') {
                        if ($palette !== null) {
                            throw new InvalidImageException(sprintf('PNG contains multiple PLTE chunks: %s', $path));
                        }

                        $palette = $chunkData;
                    } else {
                        if ($transparency !== null) {
                            throw new InvalidImageException(sprintf('PNG contains multiple tRNS chunks: %s', $path));
                        }

                        $transparency = $chunkData;
                    }

                    break;
            }
        }

        if ($header === null) {
            throw new InvalidImageException(sprintf('PNG metadata is missing: %s', $path));
        }

        if ($idatParts === []) {
            throw new InvalidImageException(sprintf('PNG image data is missing: %s', $path));
        }

        if (!$seenIend) {
            throw new InvalidImageException(sprintf('PNG end chunk is missing: %s', $path));
        }

        self::assertPaletteAndTransparency($header, $palette, $transparency, $path);

        $idat = implode('', $idatParts);
        $colorType = $header['colorType'];
        $key = hash('sha256', "png\0" . pack('NNCC', $header['width'], $header['height'], $header['bitDepth'], $colorType)
            . "\0" . $palette . "\0" . $transparency . "\0" . $idat);

        if ($header['interlace'] === 0 && $transparency === null && $colorType !== 4 && $colorType !== 6) {
            return new PdfImage(
                $key,
                $path,
                $idat,
                $header['width'],
                $header['height'],
                $header['bitDepth'],
                $colorType === 0 ? '/DeviceGray' : '/DeviceRGB',
                '/FlateDecode',
                new ImageDecodeParameters(15, $header['channels'], $header['bitDepth'], $header['width']),
                $colorType === 3 ? $palette : null
            );
        }

        if (!function_exists('inflate_init') || !function_exists('deflate_init')) {
            throw new UnsupportedImageException(
                sprintf(
                    'PNG images with transparency, an alpha channel or interlacing require the zlib extension. Unsupported file: %s',
                    $path
                )
            );
        }

        return (new PngImageDecoder($path, $key, $header, $palette, $transparency))->decode($idat);
    }

    /**
     * @return array{width: int, height: int, bitDepth: int, colorType: 0|2|3|4|6, interlace: 0|1, channels: int}
     */
    private static function parseHeader(string $chunkData, string $path): array
    {
        if (strlen($chunkData) !== 13) {
            throw new InvalidImageException(sprintf('PNG IHDR chunk is invalid: %s', $path));
        }

        $width = self::readUInt32($chunkData, 0);
        $height = self::readUInt32($chunkData, 4);
        $bitDepth = ord($chunkData[8]);
        $colorType = ord($chunkData[9]);
        $compressionMethod = ord($chunkData[10]);
        $filterMethod = ord($chunkData[11]);
        $interlaceMethod = ord($chunkData[12]);

        if ($width <= 0 || $height <= 0) {
            throw new InvalidImageException(sprintf('PNG dimensions must be positive: %s', $path));
        }

        if (!in_array($colorType, [0, 2, 3, 4, 6], true)) {
            throw new InvalidImageException(sprintf('PNG color type %d is invalid: %s', $colorType, $path));
        }

        if (!in_array($bitDepth, self::VALID_BIT_DEPTHS[$colorType], true)) {
            throw new InvalidImageException(
                sprintf('PNG bit depth %d is invalid for color type %d: %s', $bitDepth, $colorType, $path)
            );
        }

        if ($compressionMethod !== 0 || $filterMethod !== 0) {
            throw new UnsupportedImageException(
                sprintf('Only standard PNG compression and filtering are supported in this alpha. Unsupported file: %s', $path)
            );
        }

        if ($interlaceMethod > 1) {
            throw new InvalidImageException(sprintf('PNG interlace method %d is invalid: %s', $interlaceMethod, $path));
        }

        return [
            'width' => $width,
            'height' => $height,
            'bitDepth' => $bitDepth,
            'colorType' => $colorType,
            'interlace' => $interlaceMethod,
            'channels' => self::CHANNELS_BY_COLOR_TYPE[$colorType],
        ];
    }

    /**
     * @param array{width: int, height: int, bitDepth: int, colorType: 0|2|3|4|6, interlace: 0|1, channels: int} $header
     */
    private static function assertPaletteAndTransparency(array $header, ?string $palette, ?string $transparency, string $path): void
    {
        $colorType = $header['colorType'];

        if ($colorType === 3 && ($palette === null || $palette === '' || strlen($palette) % 3 !== 0 || strlen($palette) > 768)) {
            throw new InvalidImageException(sprintf('PNG palette is missing or invalid for an indexed image: %s', $path));
        }

        if ($transparency === null) {
            return;
        }

        $isValid = match ($colorType) {
            0 => strlen($transparency) === 2,
            2 => strlen($transparency) === 6,
            3 => strlen($transparency) <= intdiv(strlen($palette), 3),
            default => false,
        };

        if (!$isValid) {
            throw new InvalidImageException(
                sprintf('PNG transparency chunk is not valid for color type %d: %s', $colorType, $path)
            );
        }
    }

    private static function readUInt32(string $data, int $offset): int
    {
        $bytes = substr($data, $offset, 4);

        if (strlen($bytes) !== 4) {
            throw new InvalidImageException('Unexpected end of PNG data while reading an unsigned 32-bit integer.');
        }

        return (ord($bytes[0]) << 24)
            | (ord($bytes[1]) << 16)
            | (ord($bytes[2]) << 8)
            | ord($bytes[3]);
    }
}
