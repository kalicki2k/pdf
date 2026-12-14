<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\PdfImport;

use Kalle\Pdf\Exception\InvalidDocumentException;
use Kalle\Pdf\Internal\PdfImport\Syntax\PdfDictionaryValue;
use Kalle\Pdf\Internal\PdfImport\Syntax\PdfHexStringValue;
use Kalle\Pdf\Internal\PdfImport\Syntax\PdfIndirectReferenceValue;
use Kalle\Pdf\Internal\PdfImport\Syntax\PdfLiteralStringValue;
use Kalle\Pdf\Internal\PdfImport\Syntax\PdfNameValue;
use Kalle\Pdf\Internal\PdfImport\Syntax\PdfNumberValue;

final class PdfValueSerializer
{
    /**
     * @param array<int, int> $referenceMap
     */
    public function serialize(mixed $value, array $referenceMap = []): string
    {
        if ($value === null) {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if ($value instanceof PdfNumberValue) {
            return $value->lexeme();
        }

        if ($value instanceof PdfNameValue) {
            return '/' . $value->name();
        }

        if ($value instanceof PdfLiteralStringValue) {
            return $value->rawLexeme();
        }

        if ($value instanceof PdfHexStringValue) {
            return $value->rawLexeme();
        }

        if ($value instanceof PdfIndirectReferenceValue) {
            $mappedObjectId = $referenceMap[$value->objectId()] ?? null;

            if ($mappedObjectId === null) {
                throw new InvalidDocumentException(sprintf(
                    'Imported PDF object %d cannot be serialized because its reference map is incomplete.',
                    $value->objectId()
                ));
            }

            return sprintf('%d 0 R', $mappedObjectId);
        }

        if ($value instanceof PdfDictionaryValue) {
            if ($value->entries() === []) {
                return '<< >>';
            }

            $entries = [];

            foreach ($value->entries() as $name => $entryValue) {
                $entries[] = sprintf('/%s %s', $name, $this->serialize($entryValue, $referenceMap));
            }

            return sprintf('<< %s >>', implode(' ', $entries));
        }

        if (is_array($value)) {
            if ($value === []) {
                return '[]';
            }

            return sprintf(
                '[ %s ]',
                implode(' ', array_map(fn (mixed $entry): string => $this->serialize($entry, $referenceMap), $value))
            );
        }

        throw new InvalidDocumentException('Imported PDF serialization encountered an unsupported internal value.');
    }
}
