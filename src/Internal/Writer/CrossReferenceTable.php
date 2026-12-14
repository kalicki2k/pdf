<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Writer;

final class CrossReferenceTable
{
    /**
     * @param array<int, int> $offsets
     */
    public function build(array $offsets, int $objectCount): string
    {
        $lines = [
            'xref',
            sprintf('0 %d', $objectCount + 1),
            '0000000000 65535 f ',
        ];

        for ($objectId = 1; $objectId <= $objectCount; $objectId++) {
            $lines[] = sprintf('%010d 00000 n ', $offsets[$objectId] ?? 0);
        }

        return implode("\n", $lines) . "\n";
    }
}
