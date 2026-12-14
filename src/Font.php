<?php

declare(strict_types=1);

namespace Kalle\Pdf;

use Kalle\Pdf\Internal\Text\FontReference;

final readonly class Font
{
    public function __construct(
        private FontReference $reference,
        private string $documentContextId
    ) {}

    /**
     * @internal
     */
    public function reference(): FontReference
    {
        return $this->reference;
    }

    /**
     * @internal
     */
    public function documentContextId(): string
    {
        return $this->documentContextId;
    }
}
