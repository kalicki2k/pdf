<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Image;

use Kalle\Pdf\Exception\InvalidImageException;
use Kalle\Pdf\Exception\UnsupportedImageException;

final class JpegImageReader
{
    public static function fromBinary(string $path, string $data): PdfImage
    {
        [$width, $height, $bitsPerComponent, $colorSpaceName] = self::parseMetadata($data, $path);

        return new PdfImage(
            hash('sha256', "jpeg\0" . $data),
            $path,
            $data,
            $width,
            $height,
            $bitsPerComponent,
            $colorSpaceName,
            '/DCTDecode'
        );
    }

    /**
     * @return array{0: int, 1: int, 2: int, 3: string}
     */
    private static function parseMetadata(string $data, string $path): array
    {
        $length = strlen($data);

        if ($length < 4 || $data[0] !== "\xFF" || $data[1] !== "\xD8") {
            throw new UnsupportedImageException(
                sprintf('Only JPEG images are supported in this alpha. Unsupported file: %s', $path)
            );
        }

        $offset = 2;

        while ($offset < $length) {
            while ($offset < $length && $data[$offset] !== "\xFF") {
                $offset++;
            }

            while ($offset < $length && $data[$offset] === "\xFF") {
                $offset++;
            }

            if ($offset >= $length) {
                break;
            }

            $marker = ord($data[$offset]);
            $offset++;

            if ($marker === 0xD9 || $marker === 0xDA) {
                break;
            }

            if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                continue;
            }

            if ($offset + 2 > $length) {
                break;
            }

            $segmentLength = self::readUInt16($data, $offset);

            if ($segmentLength < 2 || ($offset + $segmentLength) > $length) {
                break;
            }

            if (self::isStartOfFrameMarker($marker)) {
                if ($segmentLength < 8) {
                    break;
                }

                $bitsPerComponent = ord($data[$offset + 2]);
                $height = self::readUInt16($data, $offset + 3);
                $width = self::readUInt16($data, $offset + 5);
                $components = ord($data[$offset + 7]);

                if ($bitsPerComponent !== 8) {
                    throw new UnsupportedImageException(
                        sprintf('Only 8-bit JPEG images are supported in this alpha. Unsupported file: %s', $path)
                    );
                }

                $colorSpaceName = match ($components) {
                    1 => '/DeviceGray',
                    3 => '/DeviceRGB',
                    default => throw new UnsupportedImageException(
                        sprintf(
                            'Only grayscale and RGB JPEG images are supported in this alpha. Unsupported file: %s',
                            $path
                        )
                    ),
                };

                return [$width, $height, $bitsPerComponent, $colorSpaceName];
            }

            $offset += $segmentLength;
        }

        throw new InvalidImageException(sprintf('Unable to read JPEG image metadata from: %s', $path));
    }

    private static function isStartOfFrameMarker(int $marker): bool
    {
        return ($marker >= 0xC0 && $marker <= 0xCF) && !in_array($marker, [0xC4, 0xC8, 0xCC], true);
    }

    private static function readUInt16(string $data, int $offset): int
    {
        $bytes = substr($data, $offset, 2);

        if (strlen($bytes) !== 2) {
            throw new InvalidImageException('Unexpected end of JPEG data while reading an unsigned 16-bit integer.');
        }

        return (ord($bytes[0]) << 8) | ord($bytes[1]);
    }
}
