<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Writer;

final class PdfNumber
{
    public static function format(float $value): string
    {
        $formatted = number_format($value, 2, '.', '');

        return rtrim(rtrim($formatted, '0'), '.');
    }
}
