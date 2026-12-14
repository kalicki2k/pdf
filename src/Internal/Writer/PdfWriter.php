<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Writer;

use Kalle\Pdf\Exception\InvalidDocumentException;
use Kalle\Pdf\Internal\Content\DrawTextOperation;
use Kalle\Pdf\Internal\Document\DocumentDefinition;
use Kalle\Pdf\Internal\Font\FontAssetCollection;
use Kalle\Pdf\Internal\Font\TrueTypeFontAsset;
use Kalle\Pdf\Internal\Font\TrueTypeSubsetBuilder;
use Kalle\Pdf\Internal\Image\ImageAssetReference;
use Kalle\Pdf\Internal\Image\PdfImage;
use Kalle\Pdf\Internal\Metadata\DocumentMetadata;
use Kalle\Pdf\Internal\Navigation\LinkTargetDefinition;
use Kalle\Pdf\Internal\Navigation\OutlineItemDefinition;
use Kalle\Pdf\Internal\Navigation\PageLinkDefinition;
use Kalle\Pdf\Internal\PdfImport\ImportedPdfIndirectObject;
use Kalle\Pdf\Internal\PdfImport\ImportedPdfPageAsset;
use Kalle\Pdf\Internal\PdfImport\PdfValueSerializer;
use Kalle\Pdf\Internal\PdfImport\Syntax\PdfDictionaryValue;
use Kalle\Pdf\Internal\PdfImport\Syntax\PdfNameValue;
use Kalle\Pdf\Internal\PdfImport\Syntax\PdfNumberValue;
use Kalle\Pdf\Internal\Text\FontReference;
use Kalle\Pdf\Internal\Text\FontTextUsage;
use Kalle\Pdf\Internal\Text\TextEncoder;
use Kalle\Pdf\Internal\Text\TextMeasurer;
use Kalle\Pdf\Internal\Text\ToUnicodeCMapBuilder;
use LogicException;

final class PdfWriter
{
    public function write(DocumentDefinition $definition): string
    {
        $registry = new ObjectRegistry();
        $crossReferenceTable = new CrossReferenceTable();
        $resources = new ResourceRegistry();
        $originalTextEncoder = new TextEncoder($definition->fontAssets());
        $resourcePlanner = new PageResourcePlanner($definition->imageAssets(), $originalTextEncoder);
        $pageResourceUsages = [];
        $pages = $definition->pages();
        $metadata = $definition->metadata();
        $outlines = $definition->outlines();

        $catalogObjectId = $registry->reserve();
        $pagesObjectId = $registry->reserve();
        $infoObjectId = $metadata->isEmpty() ? null : $registry->reserve();
        $outlineRootObjectId = $outlines === [] ? null : $registry->reserve();
        $pageObjects = [];

        foreach ($pages as $page) {
            $pageResourceUsages[] = $resourcePlanner->plan($page, $resources);
        }

        $optimizedFontAssets = $this->buildOptimizedFontAssets(
            $definition->fontAssets(),
            $resources,
            $this->collectEmbeddedFontCodePointMappings($definition, $resources, $originalTextEncoder)
        );
        $textEncoder = new TextEncoder($optimizedFontAssets);
        $contentRenderer = new PageContentRenderer($textEncoder, new TextMeasurer($optimizedFontAssets));
        $toUnicodeCMapBuilder = new ToUnicodeCMapBuilder();
        $fontTextUsages = $this->collectFontTextUsages($definition, $resources, $textEncoder);

        foreach ($pages as $page) {
            $pageObjectId = $registry->reserve();
            $contentObjectId = $registry->reserve();
            $annotationObjectIds = [];

            foreach ($page->links() as $_) {
                $annotationObjectIds[] = $registry->reserve();
            }

            $pageObjects[] = new PageObjectReference($page, $pageObjectId, $contentObjectId, $annotationObjectIds);
        }

        $outlineObjects = $this->reserveOutlineObjects($outlines, $registry);

        $fontObjectIds = [];

        foreach ($resources->fonts() as $fontResource) {
            $fontObjectIds[$fontResource->resourceName] = $fontResource->font->isBuiltIn()
                ? FontObjectReference::builtIn($registry->reserve(), $registry->reserve())
                : FontObjectReference::embedded(
                    $registry->reserve(),
                    $registry->reserve(),
                    $registry->reserve(),
                    $registry->reserve(),
                    $registry->reserve()
                );
        }

        $imageObjectIds = [];

        foreach ($resources->images() as $imageResource) {
            $image = $definition->imageAssets()->imageFor($imageResource->asset);
            $imageObjectId = $registry->reserve();

            $imageObjectIds[$imageResource->resourceName] = $image->softMask === null
                ? ImageObjectReference::plain($imageObjectId)
                : ImageObjectReference::withSoftMask($imageObjectId, $registry->reserve());
        }

        $importedPageObjectIds = [];

        foreach ($resources->importedPages() as $importedPageResource) {
            $importedPageObjectIds[$importedPageResource->resourceName] = $this->reserveImportedPdfPageObjects(
                $definition->importedPdfAssets()->pageFor($importedPageResource->asset),
                $registry
            );
        }

        $registry->assign(
            $catalogObjectId,
            $this->buildCatalogObject($pagesObjectId, $outlineRootObjectId)
        );

        $registry->assign(
            $pagesObjectId,
            sprintf(
                '<< /Type /Pages /Count %d /Kids [ %s ] >>',
                count($pageObjects),
                implode(' ', array_map(
                    static fn (PageObjectReference $pageObject): string => sprintf('%d 0 R', $pageObject->pageObjectId),
                    $pageObjects
                ))
            )
        );

        if ($infoObjectId !== null) {
            $registry->assign($infoObjectId, $this->buildInfoObject($metadata));
        }

        foreach ($pageObjects as $index => $pageObject) {
            $pageSize = $pageObject->page->size();
            $pageResources = $pageResourceUsages[$index];
            $contentStream = $contentRenderer->render($pageObject->page, $resources);

            $registry->assign(
                $pageObject->pageObjectId,
                $this->buildPageObject(
                    $pageObject,
                    $pagesObjectId,
                    $pageResources,
                    $resources,
                    $fontObjectIds,
                    $imageObjectIds,
                    $importedPageObjectIds
                )
            );

            $registry->assign(
                $pageObject->contentObjectId,
                sprintf("<< /Length %d >>\nstream\n%sendstream", strlen($contentStream), $contentStream)
            );
        }

        foreach ($pageObjects as $pageObject) {
            foreach ($pageObject->page->links() as $index => $link) {
                $registry->assign(
                    $pageObject->annotationObjectIds[$index],
                    $this->buildLinkAnnotationObject($link, $pageObjects)
                );
            }
        }

        if ($outlineRootObjectId !== null) {
            $registry->assign(
                $outlineRootObjectId,
                $this->buildOutlineRootObject($outlineObjects)
            );

            $this->assignOutlineObjects($registry, $outlineObjects, $outlineRootObjectId, $pageObjects);
        }

        foreach ($resources->fonts() as $fontResource) {
            $fontObjectReference = $fontObjectIds[$fontResource->resourceName];
            $toUnicodeObjectId = $fontObjectReference->toUnicodeObjectId;
            $fontTextUsage = $fontTextUsages[$fontResource->resourceName] ?? null;

            if ($toUnicodeObjectId === null || $fontTextUsage === null) {
                throw new LogicException('Font resources must reserve a ToUnicode object.');
            }

            $registry->assign(
                $toUnicodeObjectId,
                $this->buildToUnicodeObject($toUnicodeCMapBuilder->build($fontTextUsage))
            );

            if ($fontResource->font->isBuiltIn()) {
                $registry->assign(
                    $fontObjectReference->fontObjectId,
                    $this->buildBuiltInFontObject($fontResource->font, $toUnicodeObjectId)
                );

                continue;
            }

            $font = $optimizedFontAssets->fontFor($fontResource->font->embeddedFont());
            $cidFontObjectId = $fontObjectReference->cidFontObjectId;
            $fontFileObjectId = $fontObjectReference->fontFileObjectId;
            $fontDescriptorObjectId = $fontObjectReference->fontDescriptorObjectId;

            if ($cidFontObjectId === null || $fontFileObjectId === null || $fontDescriptorObjectId === null) {
                throw new LogicException('Embedded font resources must reserve composite font, font file and descriptor objects.');
            }

            $registry->assign($fontFileObjectId, $this->buildFontFileObject($font));
            $registry->assign(
                $fontDescriptorObjectId,
                $this->buildFontDescriptorObject($font, $fontFileObjectId)
            );
            $registry->assign(
                $cidFontObjectId,
                $this->buildEmbeddedCidFontObject($font, $fontTextUsage, $fontDescriptorObjectId)
            );
            $registry->assign(
                $fontObjectReference->fontObjectId,
                $this->buildEmbeddedType0FontObject($font, $cidFontObjectId, $toUnicodeObjectId)
            );
        }

        foreach ($resources->images() as $imageResource) {
            $image = $definition->imageAssets()->imageFor($imageResource->asset);
            $imageObject = $imageObjectIds[$imageResource->resourceName];

            $registry->assign(
                $imageObject->imageObjectId,
                $this->buildImageObject($image, $imageObject->softMaskObjectId)
            );

            if ($imageObject->softMaskObjectId === null) {
                continue;
            }

            if ($image->softMask === null) {
                throw new LogicException('Image resources must provide a soft mask when a soft mask object is reserved.');
            }

            $registry->assign($imageObject->softMaskObjectId, $this->buildImageObject($image->softMask));
        }

        foreach ($resources->importedPages() as $importedPageResource) {
            $this->assignImportedPdfPageObjects(
                $registry,
                $definition->importedPdfAssets()->pageFor($importedPageResource->asset),
                $importedPageObjectIds[$importedPageResource->resourceName]
            );
        }

        $output = "%PDF-1.4\n% kalle/pdf\n";
        $offsets = [];

        foreach ($registry->all() as $objectId => $body) {
            $offsets[$objectId] = strlen($output);
            $output .= sprintf("%d 0 obj\n%s\nendobj\n", $objectId, $body);
        }

        $startXref = strlen($output);
        $output .= $crossReferenceTable->build($offsets, $registry->count());
        $output .= "trailer\n";
        $output .= $this->buildTrailer($registry->count() + 1, $catalogObjectId, $infoObjectId);
        $output .= "startxref\n";
        $output .= sprintf("%d\n", $startXref);
        $output .= "%%EOF";

        return $output;
    }

    /**
     * @return array<string, array<int, int>>
     */
    private function collectEmbeddedFontCodePointMappings(
        DocumentDefinition $definition,
        ResourceRegistry $resources,
        TextEncoder $textEncoder
    ): array {
        $codePointMappings = [];

        foreach ($definition->pages() as $page) {
            foreach ($page->operations() as $operation) {
                if (!$operation instanceof DrawTextOperation) {
                    continue;
                }

                foreach ($textEncoder->encodeBytes($operation->textRun()) as $encodedText) {
                    $font = $encodedText->font();

                    if (!$font->isEmbedded()) {
                        continue;
                    }

                    $resourceName = $resources->fontResourceName($font);
                    $codePointMappings[$resourceName] ??= [];

                    foreach ($encodedText->codePoints() as $index => $codePoint) {
                        $originalGlyphId = $encodedText->codeUnits()[$index];
                        $existingGlyphId = $codePointMappings[$resourceName][$codePoint] ?? null;

                        if ($existingGlyphId !== null && $existingGlyphId !== $originalGlyphId) {
                            throw new InvalidDocumentException(sprintf(
                                'Font "%s" cannot build a stable embedded subset because code point U+%04X resolves to multiple glyphs.',
                                $font->key(),
                                $codePoint
                            ));
                        }

                        $codePointMappings[$resourceName][$codePoint] = $originalGlyphId;
                    }
                }
            }
        }

        foreach ($codePointMappings as &$mapping) {
            ksort($mapping);
        }
        unset($mapping);

        return $codePointMappings;
    }

    /**
     * @param array<string, array<int, int>> $embeddedCodePointMappings
     */
    private function buildOptimizedFontAssets(
        FontAssetCollection $originalFontAssets,
        ResourceRegistry $resources,
        array $embeddedCodePointMappings
    ): FontAssetCollection {
        $optimizedFonts = [];

        foreach ($originalFontAssets->fonts() as $font) {
            $optimizedFonts[$font->key] = $font;
        }

        $subsetBuilder = new TrueTypeSubsetBuilder();

        foreach ($resources->fonts() as $fontResource) {
            if (!$fontResource->font->isEmbedded()) {
                continue;
            }

            $resourceName = $fontResource->resourceName;
            $codePointMapping = $embeddedCodePointMappings[$resourceName] ?? null;

            if ($codePointMapping === null || $codePointMapping === []) {
                continue;
            }

            $font = $originalFontAssets->fontFor($fontResource->font->embeddedFont());
            $optimizedFonts[$font->key] = $subsetBuilder->build($font, $codePointMapping);
        }

        return new FontAssetCollection(
            $optimizedFonts,
            $originalFontAssets->fallbackFonts(),
            $originalFontAssets->unsupportedTextBehavior()
        );
    }

    private function buildCatalogObject(int $pagesObjectId, ?int $outlineRootObjectId): string
    {
        $parts = [
            '/Type /Catalog',
            sprintf('/Pages %d 0 R', $pagesObjectId),
        ];

        if ($outlineRootObjectId !== null) {
            $parts[] = sprintf('/Outlines %d 0 R', $outlineRootObjectId);
        }

        return sprintf('<< %s >>', implode(' ', $parts));
    }

    /**
     * @param array<string, FontObjectReference> $fontObjectIds
     * @param array<string, ImageObjectReference> $imageObjectIds
     * @param array<string, ImportedPdfPageObjectReference> $importedPageObjectIds
     */
    private function buildResourceDictionary(
        PageResourceUsage $usage,
        ResourceRegistry $resources,
        array $fontObjectIds,
        array $imageObjectIds,
        array $importedPageObjectIds
    ): string {
        $sections = [];

        if ($usage->fonts() !== []) {
            $fontEntries = array_map(
                static function (FontReference $font) use ($resources, $fontObjectIds): string {
                    $resourceName = $resources->fontResourceName($font);

                    return sprintf('/%s %d 0 R', $resourceName, $fontObjectIds[$resourceName]->fontObjectId);
                },
                $usage->fonts()
            );

            $sections[] = sprintf('/Font << %s >>', implode(' ', $fontEntries));
        }

        $xObjectEntries = [];

        if ($usage->images() !== []) {
            $xObjectEntries = array_merge(
                $xObjectEntries,
                array_map(
                    static function (ImageAssetReference $image) use ($resources, $imageObjectIds): string {
                        $resourceName = $resources->imageResourceName($image);

                        return sprintf('/%s %d 0 R', $resourceName, $imageObjectIds[$resourceName]->imageObjectId);
                    },
                    $usage->images()
                )
            );
        }

        if ($usage->importedPages() !== []) {
            $xObjectEntries = array_merge(
                $xObjectEntries,
                array_map(
                    static function ($page) use ($resources, $importedPageObjectIds): string {
                        $resourceName = $resources->importedPageResourceName($page);

                        return sprintf(
                            '/%s %d 0 R',
                            $resourceName,
                            $importedPageObjectIds[$resourceName]->wrapperFormObjectId
                        );
                    },
                    $usage->importedPages()
                )
            );
        }

        if ($xObjectEntries !== []) {
            $sections[] = sprintf('/XObject << %s >>', implode(' ', $xObjectEntries));
        }

        if ($sections === []) {
            return '<< >>';
        }

        return sprintf('<< %s >>', implode(' ', $sections));
    }

    /**
     * @param array<string, FontObjectReference> $fontObjectIds
     * @param array<string, ImageObjectReference> $imageObjectIds
     * @param array<string, ImportedPdfPageObjectReference> $importedPageObjectIds
     */
    private function buildPageObject(
        PageObjectReference $pageObject,
        int $pagesObjectId,
        PageResourceUsage $pageResources,
        ResourceRegistry $resources,
        array $fontObjectIds,
        array $imageObjectIds,
        array $importedPageObjectIds
    ): string {
        $pageSize = $pageObject->page->size();
        $parts = [
            '/Type /Page',
            sprintf('/Parent %d 0 R', $pagesObjectId),
            sprintf('/MediaBox [0 0 %s %s]', PdfNumber::format($pageSize->width()), PdfNumber::format($pageSize->height())),
            sprintf(
                '/Resources %s',
                $this->buildResourceDictionary(
                    $pageResources,
                    $resources,
                    $fontObjectIds,
                    $imageObjectIds,
                    $importedPageObjectIds
                )
            ),
            sprintf('/Contents %d 0 R', $pageObject->contentObjectId),
        ];

        if ($pageObject->annotationObjectIds !== []) {
            $parts[] = sprintf(
                '/Annots [ %s ]',
                implode(' ', array_map(
                    static fn (int $annotationObjectId): string => sprintf('%d 0 R', $annotationObjectId),
                    $pageObject->annotationObjectIds
                ))
            );
        }

        return sprintf('<< %s >>', implode(' ', $parts));
    }

    /**
     * @param list<PageObjectReference> $pageObjects
     */
    private function buildLinkAnnotationObject(PageLinkDefinition $link, array $pageObjects): string
    {
        $parts = [
            '/Type /Annot',
            '/Subtype /Link',
            sprintf(
                '/Rect [%s %s %s %s]',
                PdfNumber::format($link->rect()->x()),
                PdfNumber::format($link->rect()->y()),
                PdfNumber::format($link->rect()->maxX()),
                PdfNumber::format($link->rect()->maxY())
            ),
            '/Border [0 0 0]',
        ];

        if ($link->target()->isUrl()) {
            $parts[] = sprintf(
                '/A << /S /URI /URI (%s) >>',
                PdfLiteralString::escape($link->target()->urlValue())
            );
        } else {
            $parts[] = sprintf('/Dest %s', $this->buildPageDestination($link->target(), $pageObjects));
        }

        return sprintf('<< %s >>', implode(' ', $parts));
    }

    /**
     * @param list<OutlineObjectReference> $outlineObjects
     */
    private function buildOutlineRootObject(array $outlineObjects): string
    {
        if ($outlineObjects === []) {
            return '<< /Type /Outlines /Count 0 >>';
        }

        return sprintf(
            '<< /Type /Outlines /First %d 0 R /Last %d 0 R /Count %d >>',
            $outlineObjects[0]->objectId,
            $outlineObjects[array_key_last($outlineObjects)]->objectId,
            $this->countOutlineNodes($outlineObjects)
        );
    }

    private function reserveImportedPdfPageObjects(
        ImportedPdfPageAsset $page,
        ObjectRegistry $registry
    ): ImportedPdfPageObjectReference {
        $childFormObjectIds = [];

        foreach ($page->contentStreams() as $_) {
            $childFormObjectIds[] = $registry->reserve();
        }

        $clonedObjectIds = [];

        foreach (array_keys($page->dependentObjects()) as $sourceObjectId) {
            $clonedObjectIds[$sourceObjectId] = $registry->reserve();
        }

        return new ImportedPdfPageObjectReference($registry->reserve(), $childFormObjectIds, $clonedObjectIds);
    }

    private function assignImportedPdfPageObjects(
        ObjectRegistry $registry,
        ImportedPdfPageAsset $page,
        ImportedPdfPageObjectReference $objectReference
    ): void {
        $serializer = new PdfValueSerializer();
        $resourceMap = $objectReference->clonedObjectIds;

        foreach ($page->dependentObjects() as $sourceObjectId => $object) {
            $registry->assign(
                $objectReference->clonedObjectIds[$sourceObjectId],
                $this->buildImportedPdfObject($object, $serializer, $resourceMap)
            );
        }

        foreach ($page->contentStreams() as $index => $contentStream) {
            $entries = [
                'Type' => new PdfNameValue('XObject'),
                'Subtype' => new PdfNameValue('Form'),
                'FormType' => new PdfNumberValue('1'),
                'BBox' => $this->rectangleArray(
                    $page->mediaBoxLeft(),
                    $page->mediaBoxBottom(),
                    $page->mediaBoxLeft() + $page->size()->width(),
                    $page->mediaBoxBottom() + $page->size()->height()
                ),
                'Resources' => $page->resources() ?? new PdfDictionaryValue([]),
            ];

            foreach ($contentStream->dictionary()->without('Length', 'Type', 'Subtype', 'FormType', 'BBox', 'Resources')->entries() as $name => $value) {
                $entries[$name] = $value;
            }

            $registry->assign(
                $objectReference->childFormObjectIds[$index],
                $this->buildImportedPdfStreamObject(
                    new PdfDictionaryValue($entries),
                    $contentStream->data(),
                    $serializer,
                    $resourceMap
                )
            );
        }

        $childEntries = [];

        foreach ($objectReference->childFormObjectIds as $index => $childFormObjectId) {
            $childEntries['C' . ($index + 1)] = $childFormObjectId;
        }

        $registry->assign(
            $objectReference->wrapperFormObjectId,
            $this->buildWrapperFormObject(
                $page,
                $childEntries,
                $this->buildImportedPdfWrapperStream($page, count($objectReference->childFormObjectIds))
            )
        );
    }

    /**
     * @param array<int, int> $resourceMap
     */
    private function buildImportedPdfObject(
        ImportedPdfIndirectObject $object,
        PdfValueSerializer $serializer,
        array $resourceMap
    ): string {
        if ($object->isStream()) {
            return $this->buildImportedPdfStreamObject(
                $this->expectImportedPdfDictionary(
                    $object->value(),
                    'Imported PDF stream dependencies must use dictionary bodies.'
                ),
                $object->streamData() ?? '',
                $serializer,
                $resourceMap
            );
        }

        return $serializer->serialize($object->value(), $resourceMap);
    }

    /**
     * @param array<int, int> $resourceMap
     */
    private function buildImportedPdfStreamObject(
        PdfDictionaryValue $dictionary,
        string $streamData,
        PdfValueSerializer $serializer,
        array $resourceMap
    ): string {
        $entries = $dictionary->without('Length')->entries();
        $entries['Length'] = new PdfNumberValue((string) strlen($streamData));

        return sprintf(
            "%s\nstream\n%sendstream",
            $serializer->serialize(new PdfDictionaryValue($entries), $resourceMap),
            $streamData
        );
    }

    /**
     * @param array<string, int> $childEntries
     */
    private function buildWrapperFormObject(
        ImportedPdfPageAsset $page,
        array $childEntries,
        string $stream
    ): string {
        $xObjectEntries = [];

        foreach ($childEntries as $name => $objectId) {
            $xObjectEntries[] = sprintf('/%s %d 0 R', $name, $objectId);
        }

        $resourceDictionary = $xObjectEntries === []
            ? '<< >>'
            : sprintf('<< /XObject << %s >> >>', implode(' ', $xObjectEntries));

        return sprintf(
            "<< /Type /XObject /Subtype /Form /FormType 1 /BBox [0 0 %s %s] /Resources %s /Length %d >>\nstream\n%sendstream",
            PdfNumber::format($page->size()->width()),
            PdfNumber::format($page->size()->height()),
            $resourceDictionary,
            strlen($stream),
            $stream
        );
    }

    private function buildImportedPdfWrapperStream(ImportedPdfPageAsset $page, int $childCount): string
    {
        $builder = new ContentStreamBuilder();
        $builder->saveGraphicsState();

        if ($page->mediaBoxLeft() !== 0.0 || $page->mediaBoxBottom() !== 0.0) {
            $builder->concatenateMatrix(
                1.0,
                0.0,
                0.0,
                1.0,
                -$page->mediaBoxLeft(),
                -$page->mediaBoxBottom()
            );
        }

        for ($index = 0; $index < $childCount; ++$index) {
            $builder->drawExternalObject('C' . ($index + 1));
        }

        $builder->restoreGraphicsState();

        return $builder->build();
    }

    /**
     * @return list<PdfNumberValue>
     */
    private function rectangleArray(float $left, float $bottom, float $right, float $top): array
    {
        return [
            new PdfNumberValue(PdfNumber::format($left)),
            new PdfNumberValue(PdfNumber::format($bottom)),
            new PdfNumberValue(PdfNumber::format($right)),
            new PdfNumberValue(PdfNumber::format($top)),
        ];
    }

    private function expectImportedPdfDictionary(mixed $value, string $message): PdfDictionaryValue
    {
        if (!$value instanceof PdfDictionaryValue) {
            throw new InvalidDocumentException($message);
        }

        return $value;
    }

    /**
     * @param list<PageObjectReference> $pageObjects
     */
    private function buildOutlineItemObject(
        OutlineObjectReference $outlineObject,
        int $parentObjectId,
        ?int $previousObjectId,
        ?int $nextObjectId,
        array $pageObjects,
    ): string {
        $outline = $outlineObject->outline;
        $parts = [
            sprintf('/Title (%s)', PdfLiteralString::escape($outline->title())),
            sprintf('/Parent %d 0 R', $parentObjectId),
        ];

        if ($previousObjectId !== null) {
            $parts[] = sprintf('/Prev %d 0 R', $previousObjectId);
        }

        if ($nextObjectId !== null) {
            $parts[] = sprintf('/Next %d 0 R', $nextObjectId);
        }

        if ($outlineObject->children !== []) {
            $parts[] = sprintf('/First %d 0 R', $outlineObject->children[0]->objectId);
            $parts[] = sprintf(
                '/Last %d 0 R',
                $outlineObject->children[array_key_last($outlineObject->children)]->objectId
            );
            $parts[] = sprintf('/Count %d', $this->countOutlineNodes($outlineObject->children));
        }

        if ($outline->target()->isUrl()) {
            $parts[] = sprintf(
                '/A << /S /URI /URI (%s) >>',
                PdfLiteralString::escape($outline->target()->urlValue())
            );
        } else {
            $parts[] = sprintf('/Dest %s', $this->buildPageDestination($outline->target(), $pageObjects));
        }

        return sprintf('<< %s >>', implode(' ', $parts));
    }

    /**
     * @param list<OutlineItemDefinition> $outlines
     *
     * @return list<OutlineObjectReference>
     */
    private function reserveOutlineObjects(array $outlines, ObjectRegistry $registry): array
    {
        return array_map(
            fn (OutlineItemDefinition $outline): OutlineObjectReference => new OutlineObjectReference(
                $outline,
                $registry->reserve(),
                $this->reserveOutlineObjects($outline->children(), $registry)
            ),
            $outlines
        );
    }

    /**
     * @param list<OutlineObjectReference> $outlineObjects
     * @param list<PageObjectReference> $pageObjects
     */
    private function assignOutlineObjects(
        ObjectRegistry $registry,
        array $outlineObjects,
        int $parentObjectId,
        array $pageObjects
    ): void {
        foreach ($outlineObjects as $index => $outlineObject) {
            $registry->assign(
                $outlineObject->objectId,
                $this->buildOutlineItemObject(
                    $outlineObject,
                    $parentObjectId,
                    $index > 0 ? $outlineObjects[$index - 1]->objectId : null,
                    $index < count($outlineObjects) - 1 ? $outlineObjects[$index + 1]->objectId : null,
                    $pageObjects
                )
            );

            if ($outlineObject->children !== []) {
                $this->assignOutlineObjects($registry, $outlineObject->children, $outlineObject->objectId, $pageObjects);
            }
        }
    }

    /**
     * @param list<OutlineObjectReference> $outlineObjects
     */
    private function countOutlineNodes(array $outlineObjects): int
    {
        $count = 0;

        foreach ($outlineObjects as $outlineObject) {
            ++$count;
            $count += $this->countOutlineNodes($outlineObject->children);
        }

        return $count;
    }

    /**
     * @param list<PageObjectReference> $pageObjects
     */
    private function buildPageDestination(LinkTargetDefinition $target, array $pageObjects): string
    {
        $pageObject = $pageObjects[$target->pageIndex()] ?? null;

        if ($pageObject === null) {
            throw new LogicException(sprintf('Page target index %d is not available.', $target->pageIndex()));
        }

        return sprintf(
            '[%d 0 R /FitH %s]',
            $pageObject->pageObjectId,
            PdfNumber::format($target->pageY() ?? $pageObject->page->size()->height())
        );
    }

    private function buildImageObject(PdfImage $image, ?int $softMaskObjectId = null): string
    {
        $parts = [
            '/Type /XObject',
            '/Subtype /Image',
            sprintf('/Width %d', $image->width),
            sprintf('/Height %d', $image->height),
            sprintf('/ColorSpace %s', $image->palette === null
                ? $image->colorSpaceName
                : $this->buildIndexedColorSpace($image->colorSpaceName, $image->palette)),
            sprintf('/BitsPerComponent %d', $image->bitsPerComponent),
            sprintf('/Filter %s', $image->filterName),
        ];

        if ($image->decodeParameters !== null) {
            $parts[] = sprintf(
                '/DecodeParms << /Predictor %d /Colors %d /BitsPerComponent %d /Columns %d >>',
                $image->decodeParameters->predictor,
                $image->decodeParameters->colors,
                $image->decodeParameters->bitsPerComponent,
                $image->decodeParameters->columns
            );
        }

        if ($softMaskObjectId !== null) {
            $parts[] = sprintf('/SMask %d 0 R', $softMaskObjectId);
        }

        $parts[] = sprintf('/Length %d', strlen($image->data));

        return sprintf("<< %s >>\nstream\n%s\nendstream", implode(' ', $parts), $image->data);
    }

    private function buildIndexedColorSpace(string $baseColorSpace, string $palette): string
    {
        $hex = strtoupper(bin2hex($palette));

        return sprintf(
            '[/Indexed %s %d <%s>]',
            $baseColorSpace,
            intdiv(strlen($palette), 3) - 1,
            implode("\n", str_split($hex, 64))
        );
    }

    private function buildBuiltInFontObject(FontReference $font, int $toUnicodeObjectId): string
    {
        return sprintf(
            '<< /Type /Font /Subtype /Type1 /BaseFont /%s /Encoding /WinAnsiEncoding /ToUnicode %d 0 R >>',
            $font->baseFont()->value,
            $toUnicodeObjectId
        );
    }

    private function buildEmbeddedType0FontObject(
        TrueTypeFontAsset $font,
        int $cidFontObjectId,
        int $toUnicodeObjectId
    ): string {
        return sprintf(
            '<< /Type /Font /Subtype /Type0 /BaseFont /%s /Encoding /Identity-H /DescendantFonts [ %d 0 R ] /ToUnicode %d 0 R >>',
            $font->postScriptName,
            $cidFontObjectId,
            $toUnicodeObjectId
        );
    }

    private function buildEmbeddedCidFontObject(
        TrueTypeFontAsset $font,
        FontTextUsage $usage,
        int $descriptorObjectId
    ): string {
        return sprintf(
            '<< /Type /Font /Subtype /CIDFontType2 /BaseFont /%s /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor %d 0 R /DW %d /W [ %s ] /CIDToGIDMap /Identity >>',
            $font->postScriptName,
            $descriptorObjectId,
            $font->missingWidth,
            $this->buildEmbeddedWidthArray($font, $usage)
        );
    }

    private function buildFontDescriptorObject(TrueTypeFontAsset $font, int $fontFileObjectId): string
    {
        return sprintf(
            '<< /Type /FontDescriptor /FontName /%s /Flags %d /FontBBox [%d %d %d %d] /ItalicAngle %s /Ascent %d /Descent %d /CapHeight %d /StemV %d /MissingWidth %d /FontFile2 %d 0 R >>',
            $font->postScriptName,
            $font->flags,
            $font->fontBBox[0],
            $font->fontBBox[1],
            $font->fontBBox[2],
            $font->fontBBox[3],
            PdfNumber::format($font->italicAngle),
            $font->ascent,
            $font->descent,
            $font->capHeight,
            $font->stemV,
            $font->missingWidth,
            $fontFileObjectId
        );
    }

    private function buildFontFileObject(TrueTypeFontAsset $font): string
    {
        return sprintf(
            "<< /Length %d /Length1 %d >>\nstream\n%sendstream",
            strlen($font->data),
            strlen($font->data),
            $font->data
        );
    }

    private function buildToUnicodeObject(string $cmap): string
    {
        return sprintf("<< /Length %d >>\nstream\n%sendstream", strlen($cmap), $cmap);
    }

    /**
     * @return array<string, FontTextUsage>
     *
     * @throws InvalidDocumentException
     */
    private function collectFontTextUsages(
        DocumentDefinition $definition,
        ResourceRegistry $resources,
        TextEncoder $textEncoder
    ): array {
        $usageMaps = [];
        $codeUnitByteLengths = [];

        foreach ($definition->pages() as $page) {
            foreach ($page->operations() as $operation) {
                if (!$operation instanceof DrawTextOperation) {
                    continue;
                }

                foreach ($textEncoder->encodeBytes($operation->textRun()) as $encodedText) {
                    $font = $encodedText->font();
                    $resourceName = $resources->fontResourceName($font);
                    $codeUnitByteLengths[$resourceName] ??= $encodedText->codeUnitByteLength();
                    $usageMaps[$resourceName] ??= [];
                    $codeUnits = $encodedText->codeUnits();

                    foreach ($codeUnits as $index => $codeUnit) {
                        $codePoint = $encodedText->codePoints()[$index];
                        $existingCodePoint = $usageMaps[$resourceName][$codeUnit] ?? null;

                        if ($existingCodePoint !== null && $existingCodePoint !== $codePoint) {
                            throw new InvalidDocumentException(sprintf(
                                'Font "%s" cannot build a stable ToUnicode mapping because multiple characters map to glyph code %d.',
                                $font->key(),
                                $codeUnit
                            ));
                        }

                        $usageMaps[$resourceName][$codeUnit] = $codePoint;
                    }
                }
            }
        }

        $usages = [];

        foreach ($usageMaps as $resourceName => $codePointByCodeUnit) {
            ksort($codePointByCodeUnit);
            $usages[$resourceName] = new FontTextUsage(
                $codePointByCodeUnit,
                $codeUnitByteLengths[$resourceName] ?? 1
            );
        }

        return $usages;
    }

    private function buildEmbeddedWidthArray(TrueTypeFontAsset $font, FontTextUsage $usage): string
    {
        $entries = [];

        foreach (array_keys($usage->codePointByCodeUnit()) as $glyphId) {
            $entries[] = sprintf('%d [%d]', $glyphId, $font->widthForGlyphId($glyphId));
        }

        return implode(' ', $entries);
    }

    private function buildInfoObject(DocumentMetadata $metadata): string
    {
        $parts = [];

        foreach ($metadata->entries() as $name => $value) {
            $parts[] = sprintf('/%s (%s)', $name, PdfLiteralString::escape($value));
        }

        return sprintf('<< %s >>', implode(' ', $parts));
    }

    private function buildTrailer(int $size, int $catalogObjectId, ?int $infoObjectId): string
    {
        $parts = [
            sprintf('/Size %d', $size),
            sprintf('/Root %d 0 R', $catalogObjectId),
        ];

        if ($infoObjectId !== null) {
            $parts[] = sprintf('/Info %d 0 R', $infoObjectId);
        }

        return sprintf("<< %s >>\n", implode(' ', $parts));
    }
}
