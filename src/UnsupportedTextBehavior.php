<?php

declare(strict_types=1);

namespace Kalle\Pdf;

/**
 * What happens to a character that neither the selected font nor any registered fallback font covers.
 */
enum UnsupportedTextBehavior: string
{
    /** Fail with UnsupportedTextException. */
    case Fail = 'fail';

    /** Draw U+FFFD from the first font of the chain that has it, or drop the character when none does. */
    case Replace = 'replace';
}
