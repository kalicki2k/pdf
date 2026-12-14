<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\PdfImport;

use Kalle\Pdf\Exception\InvalidPdfException;
use Kalle\Pdf\Exception\UnsupportedPdfException;
use Kalle\Pdf\Internal\PdfImport\Syntax\PdfDictionaryValue;
use Kalle\Pdf\Internal\PdfImport\Syntax\PdfHexStringValue;
use Kalle\Pdf\Internal\PdfImport\Syntax\PdfIndirectReferenceValue;
use Kalle\Pdf\Internal\PdfImport\Syntax\PdfLiteralStringValue;
use Kalle\Pdf\Internal\PdfImport\Syntax\PdfNameValue;
use Kalle\Pdf\Internal\PdfImport\Syntax\PdfNumberValue;
use Kalle\Pdf\PageSize;

final class PdfFileImporter
{
    private string $bytes = '';

    /** @var array<int, int> */
    private array $xrefOffsets = [];

    /** @var array<int, ImportedPdfIndirectObject> */
    private array $objectCache = [];

    private string $resolvedPath = '';

    /**
     * @return list<ImportedPdfPageAsset>
     *
     * @throws InvalidPdfException
     * @throws UnsupportedPdfException
     */
    public function importFromPath(string $path): array
    {
        if ($path === '') {
            throw new InvalidPdfException('PDF import path must not be empty.');
        }

        $resolvedPath = realpath($path);

        if ($resolvedPath === false || !is_file($resolvedPath)) {
            throw new InvalidPdfException(sprintf('PDF import path does not point to a readable file: "%s".', $path));
        }

        if (!is_readable($resolvedPath)) {
            throw new InvalidPdfException(sprintf('PDF import file is not readable: "%s".', $resolvedPath));
        }

        $bytes = @file_get_contents($resolvedPath);

        if ($bytes === false) {
            throw new InvalidPdfException(sprintf('Unable to read PDF import file: "%s".', $resolvedPath));
        }

        $this->bytes = $bytes;
        $this->xrefOffsets = [];
        $this->objectCache = [];
        $this->resolvedPath = $resolvedPath;

        if (!str_starts_with($this->bytes, '%PDF-')) {
            throw new InvalidPdfException(sprintf('File "%s" is not a valid PDF document.', $resolvedPath));
        }

        $trailer = $this->parseClassicCrossReferenceTable();

        if ($trailer->has('Encrypt')) {
            throw new UnsupportedPdfException('Encrypted PDFs are not supported for appendPdf() in this milestone.');
        }

        if ($trailer->has('Prev')) {
            throw new UnsupportedPdfException(
                'Incrementally updated PDFs are not supported for appendPdf() in this milestone.'
            );
        }

        $rootReference = $this->expectReference($trailer->get('Root'), 'PDF trailer must contain a /Root reference.');
        $root = $this->expectDictionary(
            $this->objectForReference($rootReference)->value(),
            'PDF root object must be a dictionary.'
        );
        $pagesReference = $this->expectReference(
            $root->get('Pages'),
            'PDF catalog must contain a /Pages reference.'
        );

        return $this->collectPageAssets($pagesReference);
    }

    /**
     * @return list<ImportedPdfPageAsset>
     */
    private function collectPageAssets(PdfIndirectReferenceValue $pagesReference): array
    {
        $pages = [];
        $this->collectPageAssetsFromNode($pagesReference, $pages, null, null, null);

        return $pages;
    }

    /**
     * @param list<ImportedPdfPageAsset> $pages
     */
    private function collectPageAssetsFromNode(
        PdfIndirectReferenceValue $reference,
        array &$pages,
        mixed $inheritedMediaBox,
        mixed $inheritedResources,
        mixed $inheritedRotate
    ): void {
        $node = $this->expectDictionary(
            $this->objectForReference($reference)->value(),
            sprintf('Page tree node %d must be a dictionary.', $reference->objectId())
        );
        $type = $this->nameValue($node->get('Type'));

        if ($type === 'Page') {
            $pages[] = $this->buildPageAsset(
                count($pages) + 1,
                $node->get('MediaBox') ?? $inheritedMediaBox,
                $node->get('Resources') ?? $inheritedResources,
                $node->get('Rotate') ?? $inheritedRotate,
                $node->get('Contents')
            );

            return;
        }

        if ($type !== 'Pages') {
            throw new InvalidPdfException(sprintf(
                'Page tree node %d must declare /Type /Pages or /Type /Page.',
                $reference->objectId()
            ));
        }

        $kids = $this->expectArray($node->get('Kids'), 'Page tree nodes must contain a /Kids array.');
        $resolvedMediaBox = $node->get('MediaBox') ?? $inheritedMediaBox;
        $resolvedResources = $node->get('Resources') ?? $inheritedResources;
        $resolvedRotate = $node->get('Rotate') ?? $inheritedRotate;

        foreach ($kids as $kid) {
            $this->collectPageAssetsFromNode(
                $this->expectReference($kid, 'Page tree /Kids entries must be indirect page references.'),
                $pages,
                $resolvedMediaBox,
                $resolvedResources,
                $resolvedRotate
            );
        }
    }

    private function buildPageAsset(
        int $pageNumber,
        mixed $mediaBoxValue,
        mixed $resourcesValue,
        mixed $rotateValue,
        mixed $contentsValue
    ): ImportedPdfPageAsset {
        $mediaBox = $this->expectArray($mediaBoxValue, 'Imported PDF pages must define a /MediaBox.');

        if (count($mediaBox) !== 4) {
            throw new InvalidPdfException('Imported PDF page /MediaBox entries must contain exactly four numbers.');
        }

        $left = $this->expectNumber($mediaBox[0], 'PDF page /MediaBox lower-left x must be numeric.')->floatValue();
        $bottom = $this->expectNumber($mediaBox[1], 'PDF page /MediaBox lower-left y must be numeric.')->floatValue();
        $right = $this->expectNumber($mediaBox[2], 'PDF page /MediaBox upper-right x must be numeric.')->floatValue();
        $top = $this->expectNumber($mediaBox[3], 'PDF page /MediaBox upper-right y must be numeric.')->floatValue();
        $width = round($right - $left, 4);
        $height = round($top - $bottom, 4);

        if (!is_finite($width) || !is_finite($height) || $width <= 0.0 || $height <= 0.0) {
            throw new InvalidPdfException('Imported PDF pages must have a positive /MediaBox size.');
        }

        if ($rotateValue !== null) {
            $rotation = $this->expectNumber($rotateValue, 'Imported PDF page /Rotate must be numeric.')
                ->intValue('Imported PDF page /Rotate must be an integer.');

            if ($rotation % 360 !== 0) {
                throw new UnsupportedPdfException(
                    'Rotated PDF pages are not supported for appendPdf() in this milestone.'
                );
            }
        }

        $resources = $resourcesValue === null
            ? null
            : $this->expectDictionaryLike($resourcesValue, 'Imported PDF page /Resources must resolve to a dictionary.');
        $contentStreams = $this->resolveContentStreams($contentsValue);
        $dependentObjects = $this->collectDependentObjects($resources, $contentStreams);

        return new ImportedPdfPageAsset(
            sprintf('external-pdf:%s:%d', sha1($this->resolvedPath), $pageNumber),
            $this->resolvedPath,
            $pageNumber,
            new PageSize($width, $height),
            $left,
            $bottom,
            $resources,
            $contentStreams,
            $dependentObjects
        );
    }

    /**
     * @return list<ImportedPdfStreamDefinition>
     */
    private function resolveContentStreams(mixed $contentsValue): array
    {
        if ($contentsValue === null) {
            return [];
        }

        if ($contentsValue instanceof PdfIndirectReferenceValue) {
            return [$this->streamDefinitionForReference($contentsValue)];
        }

        $contents = $this->expectArray(
            $contentsValue,
            'Imported PDF page /Contents must be an indirect stream or an array of indirect streams.'
        );
        $streams = [];

        foreach ($contents as $item) {
            $streams[] = $this->streamDefinitionForReference(
                $this->expectReference(
                    $item,
                    'Imported PDF page /Contents arrays must contain indirect stream references.'
                )
            );
        }

        return $streams;
    }

    private function streamDefinitionForReference(PdfIndirectReferenceValue $reference): ImportedPdfStreamDefinition
    {
        $object = $this->objectForReference($reference);
        $dictionary = $this->expectDictionary(
            $object->value(),
            sprintf('Imported PDF stream object %d must use a dictionary body.', $reference->objectId())
        );

        if (!$object->isStream()) {
            throw new InvalidPdfException(sprintf(
                'Imported PDF object %d must be a stream.',
                $reference->objectId()
            ));
        }

        return new ImportedPdfStreamDefinition($dictionary, $object->streamData() ?? '');
    }

    /**
     * @param list<ImportedPdfStreamDefinition> $contentStreams
     * @return array<int, ImportedPdfIndirectObject>
     */
    private function collectDependentObjects(?PdfDictionaryValue $resources, array $contentStreams): array
    {
        $queue = [];
        $seen = [];

        if ($resources !== null) {
            $this->enqueueReferences($queue, $seen, $this->collectReferences($resources));
        }

        foreach ($contentStreams as $contentStream) {
            $this->enqueueReferences($queue, $seen, $this->collectReferences($contentStream->dictionary()->without('Length')));
        }

        $dependencies = [];

        while ($queue !== []) {
            $reference = array_shift($queue);

            $objectId = $reference->objectId();
            $object = $this->objectForReference($reference);
            $dependencies[$objectId] = $object;
            $this->enqueueReferences($queue, $seen, $this->collectReferences($object->value()));
        }

        ksort($dependencies);

        return $dependencies;
    }

    /**
     * @param array<int, PdfIndirectReferenceValue> $queue
     * @param array<int, true> $seen
     * @param list<PdfIndirectReferenceValue> $references
     */
    private function enqueueReferences(array &$queue, array &$seen, array $references): void
    {
        foreach ($references as $reference) {
            $objectId = $reference->objectId();

            if (isset($seen[$objectId])) {
                continue;
            }

            $seen[$objectId] = true;
            $queue[] = $reference;
        }

        usort(
            $queue,
            static fn (PdfIndirectReferenceValue $left, PdfIndirectReferenceValue $right): int => $left->objectId() <=> $right->objectId()
        );
    }

    /**
     * @return list<PdfIndirectReferenceValue>
     */
    private function collectReferences(mixed $value): array
    {
        if ($value instanceof PdfIndirectReferenceValue) {
            return [$value];
        }

        if ($value instanceof PdfDictionaryValue) {
            $references = [];

            foreach ($value->entries() as $entry) {
                array_push($references, ...$this->collectReferences($entry));
            }

            return $references;
        }

        if (is_array($value)) {
            $references = [];

            foreach ($value as $entry) {
                array_push($references, ...$this->collectReferences($entry));
            }

            return $references;
        }

        return [];
    }

    /**
     * @throws InvalidPdfException
     * @throws UnsupportedPdfException
     */
    private function parseClassicCrossReferenceTable(): PdfDictionaryValue
    {
        if (!preg_match('/startxref\s+(\d+)\s+%%EOF\s*$/s', $this->bytes, $matches)) {
            throw new InvalidPdfException('The imported PDF is missing a valid startxref trailer.');
        }

        $xrefOffset = (int) $matches[1];

        if (!str_starts_with(substr($this->bytes, $xrefOffset), 'xref')) {
            throw new UnsupportedPdfException(
                'Only classic xref-table PDFs are supported for appendPdf() in this milestone.'
            );
        }

        $position = $xrefOffset + 4;

        while (true) {
            $position = $this->skipWhitespaceAndComments($position);

            if (str_starts_with(substr($this->bytes, $position), 'trailer')) {
                $position += 7;
                break;
            }

            [$startObjectId, $count, $position] = $this->parseXrefSubsectionHeader($position);

            for ($index = 0; $index < $count; ++$index) {
                if (!preg_match('/\G\s*(\d{10})\s+(\d{5})\s+([nf])/A', $this->bytes, $entry, 0, $position)) {
                    throw new InvalidPdfException('The imported PDF contains a malformed xref entry.');
                }

                if ($entry[3] === 'n') {
                    $generation = (int) $entry[2];

                    if ($generation !== 0) {
                        throw new UnsupportedPdfException(
                            'Only generation-0 indirect objects are supported for appendPdf() in this milestone.'
                        );
                    }

                    $this->xrefOffsets[$startObjectId + $index] = (int) $entry[1];
                }

                $position += strlen($entry[0]);
            }
        }

        [$trailer,] = $this->parseValue($position);

        return $this->expectDictionary($trailer, 'The imported PDF trailer must be a dictionary.');
    }

    /**
     * @return array{0:int,1:int,2:int}
     */
    private function parseXrefSubsectionHeader(int $position): array
    {
        $position = $this->skipWhitespaceAndComments($position);

        if (!preg_match('/\G(\d+)\s+(\d+)/A', $this->bytes, $matches, 0, $position)) {
            throw new InvalidPdfException('The imported PDF contains a malformed xref subsection header.');
        }

        return [(int) $matches[1], (int) $matches[2], $position + strlen($matches[0])];
    }

    private function objectForReference(PdfIndirectReferenceValue $reference): ImportedPdfIndirectObject
    {
        if ($reference->generation() !== 0) {
            throw new UnsupportedPdfException(
                'Only generation-0 indirect references are supported for appendPdf() in this milestone.'
            );
        }

        return $this->objectForId($reference->objectId());
    }

    private function objectForId(int $objectId): ImportedPdfIndirectObject
    {
        $object = $this->objectCache[$objectId] ?? null;

        if ($object !== null) {
            return $object;
        }

        $offset = $this->xrefOffsets[$objectId] ?? null;

        if ($offset === null) {
            throw new InvalidPdfException(sprintf(
                'The imported PDF references object %d which is not available in the xref table.',
                $objectId
            ));
        }

        if (!preg_match('/\G(\d+)\s+(\d+)\s+obj\b/A', $this->bytes, $matches, 0, $offset)) {
            throw new InvalidPdfException(sprintf(
                'The imported PDF object %d is malformed.',
                $objectId
            ));
        }

        if ((int) $matches[1] !== $objectId || (int) $matches[2] !== 0) {
            throw new InvalidPdfException(sprintf(
                'The imported PDF object %d does not match its xref entry.',
                $objectId
            ));
        }

        $position = $offset + strlen($matches[0]);
        [$value, $position] = $this->parseValue($position);
        $position = $this->skipWhitespaceAndComments($position);
        $streamData = null;

        if (str_starts_with(substr($this->bytes, $position), 'stream')) {
            $dictionary = $this->expectDictionary(
                $value,
                sprintf('PDF stream object %d must begin with a dictionary.', $objectId)
            );
            $position += 6;

            if (str_starts_with(substr($this->bytes, $position), "\r\n")) {
                $position += 2;
            } elseif (isset($this->bytes[$position]) && ($this->bytes[$position] === "\n" || $this->bytes[$position] === "\r")) {
                ++$position;
            } else {
                throw new InvalidPdfException(sprintf(
                    'PDF stream object %d is missing the required line break after the stream keyword.',
                    $objectId
                ));
            }

            $length = $this->streamLength($dictionary);
            $streamData = substr($this->bytes, $position, $length);

            if (strlen($streamData) !== $length) {
                throw new InvalidPdfException(sprintf(
                    'PDF stream object %d declares an invalid stream length.',
                    $objectId
                ));
            }

            $position += $length;

            if (str_starts_with(substr($this->bytes, $position), "\r\n")) {
                $position += 2;
            } elseif (isset($this->bytes[$position]) && ($this->bytes[$position] === "\n" || $this->bytes[$position] === "\r")) {
                ++$position;
            }

            if (!str_starts_with(substr($this->bytes, $position), 'endstream')) {
                throw new InvalidPdfException(sprintf(
                    'PDF stream object %d is missing endstream.',
                    $objectId
                ));
            }

            $position += 9;
            $value = $dictionary;
        }

        $position = $this->skipWhitespaceAndComments($position);

        if (!str_starts_with(substr($this->bytes, $position), 'endobj')) {
            throw new InvalidPdfException(sprintf(
                'PDF object %d is missing endobj.',
                $objectId
            ));
        }

        $object = new ImportedPdfIndirectObject($objectId, $value, $streamData);
        $this->objectCache[$objectId] = $object;

        return $object;
    }

    private function streamLength(PdfDictionaryValue $dictionary): int
    {
        $lengthValue = $dictionary->get('Length');

        if ($lengthValue instanceof PdfIndirectReferenceValue) {
            $lengthObject = $this->objectForReference($lengthValue)->value();
            $lengthValue = $this->expectNumber($lengthObject, 'PDF stream /Length references must resolve to integers.');
        }

        $length = $this->expectNumber($lengthValue, 'PDF stream /Length entries must be integers.')
            ->intValue('PDF stream /Length entries must be integers.');

        if ($length < 0) {
            throw new InvalidPdfException('PDF stream /Length values must not be negative.');
        }

        return $length;
    }

    /**
     * @return array{0:mixed,1:int}
     */
    private function parseValue(int $position): array
    {
        $position = $this->skipWhitespaceAndComments($position);
        $prefix = substr($this->bytes, $position, 2);
        $char = $this->bytes[$position] ?? null;

        if ($prefix === '<<') {
            return $this->parseDictionary($position);
        }

        if ($char === '[') {
            return $this->parseArray($position);
        }

        if ($char === '(') {
            return $this->parseLiteralString($position);
        }

        if ($char === '<') {
            return $this->parseHexString($position);
        }

        if ($char === '/') {
            return $this->parseName($position);
        }

        if (str_starts_with(substr($this->bytes, $position), 'true')) {
            return [true, $position + 4];
        }

        if (str_starts_with(substr($this->bytes, $position), 'false')) {
            return [false, $position + 5];
        }

        if (str_starts_with(substr($this->bytes, $position), 'null')) {
            return [null, $position + 4];
        }

        return $this->parseNumberOrReference($position);
    }

    /**
     * @return array{0:PdfDictionaryValue,1:int}
     */
    private function parseDictionary(int $position): array
    {
        $position += 2;
        $entries = [];

        while (true) {
            $position = $this->skipWhitespaceAndComments($position);

            if (str_starts_with(substr($this->bytes, $position), '>>')) {
                return [new PdfDictionaryValue($entries), $position + 2];
            }

            [$name, $position] = $this->parseName($position);
            [$value, $position] = $this->parseValue($position);
            $entries[$name->name()] = $value;
        }
    }

    /**
     * @return array{0:list<mixed>,1:int}
     */
    private function parseArray(int $position): array
    {
        ++$position;
        $values = [];

        while (true) {
            $position = $this->skipWhitespaceAndComments($position);

            if (($this->bytes[$position] ?? null) === ']') {
                return [$values, $position + 1];
            }

            [$value, $position] = $this->parseValue($position);
            $values[] = $value;
        }
    }

    /**
     * @return array{0:PdfLiteralStringValue,1:int}
     */
    private function parseLiteralString(int $position): array
    {
        $start = $position;
        $depth = 0;
        $escaped = false;

        do {
            $char = $this->bytes[$position] ?? null;

            if ($char === null) {
                throw new InvalidPdfException('The imported PDF contains an unterminated literal string.');
            }

            if ($escaped) {
                $escaped = false;
                ++$position;

                continue;
            }

            if ($char === '\\') {
                $escaped = true;
                ++$position;

                continue;
            }

            if ($char === '(') {
                ++$depth;
            } elseif ($char === ')') {
                --$depth;
            }

            ++$position;
        } while ($depth > 0);

        return [new PdfLiteralStringValue(substr($this->bytes, $start, $position - $start)), $position];
    }

    /**
     * @return array{0:PdfHexStringValue,1:int}
     */
    private function parseHexString(int $position): array
    {
        $end = strpos($this->bytes, '>', $position + 1);

        if ($end === false) {
            throw new InvalidPdfException('The imported PDF contains an unterminated hex string.');
        }

        return [new PdfHexStringValue(substr($this->bytes, $position, $end - $position + 1)), $end + 1];
    }

    /**
     * @return array{0:PdfNameValue,1:int}
     */
    private function parseName(int $position): array
    {
        ++$position;
        $end = $position;

        while (isset($this->bytes[$end]) && !$this->isDelimiter($this->bytes[$end])) {
            ++$end;
        }

        if ($end === $position) {
            throw new InvalidPdfException('The imported PDF contains an empty name token.');
        }

        return [new PdfNameValue(substr($this->bytes, $position, $end - $position)), $end];
    }

    /**
     * @return array{0:PdfNumberValue|PdfIndirectReferenceValue,1:int}
     */
    private function parseNumberOrReference(int $position): array
    {
        if (!preg_match('/\G[+-]?(?:\d+\.\d+|\d+|\.\d+)/A', $this->bytes, $first, 0, $position)) {
            throw new InvalidPdfException('The imported PDF contains an unsupported token in a parsed object.');
        }

        $firstLexeme = $first[0];
        $firstEnd = $position + strlen($firstLexeme);
        $referencePosition = $this->skipWhitespaceAndComments($firstEnd);

        if (preg_match('/\G[+-]?\d+/A', $this->bytes, $second, 0, $referencePosition)) {
            $secondEnd = $referencePosition + strlen($second[0]);
            $rPosition = $this->skipWhitespaceAndComments($secondEnd);

            if (($this->bytes[$rPosition] ?? null) === 'R') {
                return [
                    new PdfIndirectReferenceValue((int) $firstLexeme, (int) $second[0]),
                    $rPosition + 1,
                ];
            }
        }

        return [new PdfNumberValue($firstLexeme), $firstEnd];
    }

    private function skipWhitespaceAndComments(int $position): int
    {
        $length = strlen($this->bytes);

        while ($position < $length) {
            $char = $this->bytes[$position];

            if ($char === '%') {
                while ($position < $length && $this->bytes[$position] !== "\n" && $this->bytes[$position] !== "\r") {
                    ++$position;
                }

                continue;
            }

            if (!ctype_space($char) && $char !== "\0") {
                break;
            }

            ++$position;
        }

        return $position;
    }

    private function isDelimiter(string $char): bool
    {
        return ctype_space($char) || str_contains('[]<>{}/()%', $char) || $char === "\0";
    }

    private function expectDictionary(mixed $value, string $message): PdfDictionaryValue
    {
        if (!$value instanceof PdfDictionaryValue) {
            throw new InvalidPdfException($message);
        }

        return $value;
    }

    private function expectDictionaryLike(mixed $value, string $message): PdfDictionaryValue
    {
        if ($value instanceof PdfIndirectReferenceValue) {
            return $this->expectDictionary($this->objectForReference($value)->value(), $message);
        }

        return $this->expectDictionary($value, $message);
    }

    /**
     * @return list<mixed>
     */
    private function expectArray(mixed $value, string $message): array
    {
        if (!is_array($value)) {
            throw new InvalidPdfException($message);
        }

        return array_values($value);
    }

    private function expectReference(mixed $value, string $message): PdfIndirectReferenceValue
    {
        if (!$value instanceof PdfIndirectReferenceValue) {
            throw new InvalidPdfException($message);
        }

        return $value;
    }

    private function expectNumber(mixed $value, string $message): PdfNumberValue
    {
        if (!$value instanceof PdfNumberValue) {
            throw new InvalidPdfException($message);
        }

        return $value;
    }

    private function nameValue(mixed $value): ?string
    {
        if (!$value instanceof PdfNameValue) {
            return null;
        }

        return $value->name();
    }
}
