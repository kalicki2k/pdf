<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Writer;

final class PdfLiteralString
{
    public static function escape(string $text): string
    {
        return strtr($text, [
            '\\' => '\\\\',
            '(' => '\(',
            ')' => '\)',
        ]);
    }
}
