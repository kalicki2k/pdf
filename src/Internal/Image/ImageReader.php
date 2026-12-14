<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Image;

use Kalle\Pdf\Exception\InvalidImageException;
use Kalle\Pdf\Exception\UnsupportedImageException;

final class ImageReader
{
    public static function fromPath(string $path): PdfImage
    {
        if ($path === '') {
            throw new InvalidImageException('Image path must not be empty.');
        }

        $resolvedPath = realpath($path);

        if ($resolvedPath === false || !is_file($resolvedPath)) {
            throw new InvalidImageException(sprintf('Image file not found: %s', $path));
        }

        if (!is_readable($resolvedPath)) {
            throw new InvalidImageException(sprintf('Image file is not readable: %s', $resolvedPath));
        }

        $data = file_get_contents($resolvedPath);

        if ($data === false) {
            throw new InvalidImageException(sprintf('Unable to read image file: %s', $resolvedPath));
        }

        return match (true) {
            str_starts_with($data, "\xFF\xD8") => JpegImageReader::fromBinary($resolvedPath, $data),
            str_starts_with($data, "\x89PNG\r\n\x1A\n") => PngImageReader::fromBinary($resolvedPath, $data),
            default => throw new UnsupportedImageException(
                sprintf('Only JPEG and a limited PNG subset are supported in this alpha. Unsupported file: %s', $resolvedPath)
            ),
        };
    }
}
