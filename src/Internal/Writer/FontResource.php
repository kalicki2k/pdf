<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Writer;

use Kalle\Pdf\Internal\Text\FontReference;

final readonly class FontResource
{
    public function __construct(public FontReference $font, public string $resourceName) {}
}
