<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Writer;

final readonly class ImportedPdfPageObjectReference
{
    /**
     * @param list<int> $childFormObjectIds
     * @param array<int, int> $clonedObjectIds
     */
    public function __construct(
        public int $wrapperFormObjectId,
        public array $childFormObjectIds,
        public array $clonedObjectIds
    ) {}
}
