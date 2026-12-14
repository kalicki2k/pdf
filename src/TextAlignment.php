<?php

declare(strict_types=1);

namespace Kalle\Pdf;

/**
 * Horizontal alignment inside a fixed available width.
 */
enum TextAlignment: string
{
    case Left = 'left';
    case Center = 'center';
    case Right = 'right';
}
