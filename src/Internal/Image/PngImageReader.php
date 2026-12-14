<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Image;

use Kalle\Pdf\Exception\InvalidImageException;
use Kalle\Pdf\Exception\UnsupportedImageException;

final class PngImageReader
{
    private const SIGNATURE = "\x89PNG\r\n\x1A\n";

    public static function fromBinary(string $path, string $data): PdfImage
    {
        if (!str_starts_with($data, self::SIGNATURE)) {
            throw new UnsupportedImageException(
                sprintf('Only PNG images are supported in this reader. Unsupported file: %s', $path)
            );
        }

        $length = strlen($data);
        $offset = strlen(self::SIGNATURE);
        $metadata = null;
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
                    if ($metadata !== null) {
                        throw new InvalidImageException(sprintf('PNG contains multiple IHDR chunks: %s', $path));
                    }

                    $metadata = self::parseHeader($chunkData, $path);
                    break;

                case 'IDAT':
                    if ($metadata === null) {
                        throw new InvalidImageException(sprintf('PNG image data appears before IHDR: %s', $path));
                    }

                    $idatParts[] = $chunkData;
                    break;

                case 'IEND':
                    $seenIend = true;
                    break 2;

                case 'PLTE':
                    if ($metadata !== null && $metadata['colorType'] === 3) {
                        throw new UnsupportedImageException(
                            sprintf('Indexed PNG images are not supported in this alpha. Unsupported file: %s', $path)
                        );
                    }
                    break;

                case 'tRNS':
                    throw new UnsupportedImageException(
                        sprintf('PNG transparency is not supported in this alpha. Unsupported file: %s', $path)
                    );

                case 'acTL':
                case 'fcTL':
                case 'fdAT':
                    throw new UnsupportedImageException(
                        sprintf('Animated PNG is not supported in this alpha. Unsupported file: %s', $path)
                    );
            }
        }

        if ($metadata === null) {
            throw new InvalidImageException(sprintf('PNG metadata is missing: %s', $path));
        }

        if ($idatParts === []) {
            throw new InvalidImageException(sprintf('PNG image data is missing: %s', $path));
        }

        if (!$seenIend) {
            throw new InvalidImageException(sprintf('PNG end chunk is missing: %s', $path));
        }

        [$colorSpaceName, $colors] = match ($metadata['colorType']) {
            0 => ['/DeviceGray', 1],
            2 => ['/DeviceRGB', 3],
            default => throw new UnsupportedImageException(
                sprintf('Only grayscale and RGB PNG images are supported in this alpha. Unsupported file: %s', $path)
            ),
        };

        return new PdfImage(
            hash('sha256', "png\0" . implode('', $idatParts) . "\0" . $metadata['width'] . 'x' . $metadata['height']),
            $path,
            implode('', $idatParts),
            $metadata['width'],
            $metadata['height'],
            $metadata['bitDepth'],
            $colorSpaceName,
            '/FlateDecode',
            new ImageDecodeParameters(15, $colors, $metadata['bitDepth'], $metadata['width'])
        );
    }

    /**
     * @return array{width: int, height: int, bitDepth: int, colorType: int}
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

        if ($bitDepth !== 8) {
            throw new UnsupportedImageException(
                sprintf('Only 8-bit PNG images are supported in this alpha. Unsupported file: %s', $path)
            );
        }

        if (!in_array($colorType, [0, 2], true)) {
            throw new UnsupportedImageException(
                sprintf('Only grayscale and RGB PNG images are supported in this alpha. Unsupported file: %s', $path)
            );
        }

        if ($compressionMethod !== 0 || $filterMethod !== 0) {
            throw new UnsupportedImageException(
                sprintf('Only standard PNG compression and filtering are supported in this alpha. Unsupported file: %s', $path)
            );
        }

        if ($interlaceMethod !== 0) {
            throw new UnsupportedImageException(
                sprintf('Interlaced PNG images are not supported in this alpha. Unsupported file: %s', $path)
            );
        }

        return [
            'width' => $width,
            'height' => $height,
            'bitDepth' => $bitDepth,
            'colorType' => $colorType,
        ];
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
