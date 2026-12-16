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
use Kalle\Pdf\Internal\Text\UnicodeNormalization;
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
            $this->collectEmbeddedFontGlyphs($definition, $resources, $originalTextEncoder)
        );
        $textEncoder = new TextEncoder($optimizedFontAssets);
        $contentRenderer = new PageContentRenderer($textEncoder, new TextMeasurer($optimizedFontAssets));
        $toUnicodeCMapBuilder = new ToUnicodeCMapBuilder();

        // The characters of the text are told from the glyphs of the original fonts, which know every character.
        $fontTextUsages = $this->collectFontTextUsages($definition, $resources, $originalTextEncoder);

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

            if (!$fontResource->font->isBuiltIn()) {
                $fontTextUsage = $fontTextUsage->inSubset($optimizedFontAssets->fontFor($fontResource->font->embeddedFont()));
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
     * The glyphs that the embedded fonts draw. For every character it is the glyph that was drawn for it,
     * because that is what the font resolves the character by later. On top of that come the glyphs that no
     * character maps to directly, such as the ligatures and the parts of a decomposed character.
     *
     * @return array<string, array{codePointGlyphIds: array<int, int>, additionalGlyphIds: list<int>}>
     */
    private function collectEmbeddedFontGlyphs(
        DocumentDefinition $definition,
        ResourceRegistry $resources,
        TextEncoder $textEncoder
    ): array {
        $glyphs = [];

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
                    $glyphs[$resourceName]['codePointGlyphIds'] ??= [];
                    $glyphs[$resourceName]['drawnGlyphIds'] ??= [];
                    $codePointsByCodeUnit = $encodedText->codePointsByCodeUnit();

                    foreach ($encodedText->codeUnits() as $index => $glyphId) {
                        $glyphs[$resourceName]['drawnGlyphIds'][$glyphId] = true;

                        foreach ($codePointsByCodeUnit[$index] as $codePoint) {
                            $glyphs[$resourceName]['codePointGlyphIds'][$codePoint] = $glyphId;
                        }
                    }
                }
            }
        }

        foreach ($glyphs as $resourceName => $fontGlyphs) {
            ksort($fontGlyphs['codePointGlyphIds']);
            $glyphs[$resourceName]['additionalGlyphIds'] = array_keys(array_diff_key(
                $fontGlyphs['drawnGlyphIds'],
                array_flip($fontGlyphs['codePointGlyphIds'])
            ));
        }

        return $glyphs;
    }

    /**
     * Replaces every embedded font that shows text with a subset that holds only the glyphs it draws.
     * The subset keeps the reference to its source font, because the text is shaped with the source font's
     * layout tables and the glyph ids are translated afterwards.
     *
     * @param array<string, array{codePointGlyphIds: array<int, int>, additionalGlyphIds: list<int>}> $embeddedFontGlyphs
     */
    private function buildOptimizedFontAssets(
        FontAssetCollection $originalFontAssets,
        ResourceRegistry $resources,
        array $embeddedFontGlyphs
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

            $fontGlyphs = $embeddedFontGlyphs[$fontResource->resourceName] ?? null;

            if ($fontGlyphs === null || $fontGlyphs['codePointGlyphIds'] === []) {
                continue;
            }

            $font = $originalFontAssets->fontFor($fontResource->font->embeddedFont());
            $optimizedFonts[$font->key] = $subsetBuilder->build(
                $font,
                $fontGlyphs['codePointGlyphIds'],
                $fontGlyphs['additionalGlyphIds']
            );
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
            (int) round($font->missingWidth),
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
            (int) round($font->missingWidth),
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
     * For every glyph of a font, the characters it shows, and every glyph it draws. A glyph that appears for
     * different characters, like a space shared with a no-break space or a ligature typed as one character,
     * keeps the characters of its first use. A character that was taken apart into several glyphs keeps its
     * first glyph when nothing else claims it; otherwise its glyphs stand for their own characters, see
     * {@see charactersOfGlyphs()} and {@see takeCharactersApart()}.
     *
     * @return array<string, FontTextUsage>
     */
    private function collectFontTextUsages(
        DocumentDefinition $definition,
        ResourceRegistry $resources,
        TextEncoder $textEncoder
    ): array {
        /** @var array<string, array<int, list<non-empty-list<int>>>> $uses by resource and glyph: the characters of each of its uses as a character of its own */
        $uses = [];
        /** @var array<string, list<array{codePoints: list<int>, glyphs: list<array{glyphId: int, own: null|int}>}>> $pending by resource: a character that was taken apart and is not made of the characters of its glyphs, with its glyphs and the character the font maps to each */
        $pending = [];
        $glyphIds = [];
        $codeUnitByteLengths = [];
        $charactersByGlyph = [];
        $fontAssets = $definition->fontAssets();

        foreach ($definition->pages() as $page) {
            foreach ($page->operations() as $operation) {
                if (!$operation instanceof DrawTextOperation) {
                    continue;
                }

                foreach ($textEncoder->encodeBytes($operation->textRun()) as $encodedText) {
                    $resourceName = $resources->fontResourceName($encodedText->font());
                    $codeUnitByteLengths[$resourceName] ??= $encodedText->codeUnitByteLength();
                    $uses[$resourceName] ??= [];
                    $glyphIds[$resourceName] ??= [];
                    $codeUnits = $encodedText->codeUnits();
                    $codePointsByCodeUnit = $encodedText->codePointsByCodeUnit();

                    foreach ($codeUnits as $codeUnit) {
                        $glyphIds[$resourceName][$codeUnit] = true;
                    }

                    $font = $encodedText->font()->isBuiltIn()
                        ? null
                        : $fontAssets->fontFor($encodedText->font()->embeddedFont());
                    $count = count($codeUnits);

                    for ($start = 0; $start < $count; $start++) {
                        if ($codePointsByCodeUnit[$start] === []) {
                            continue;
                        }

                        // The glyphs behind the first one belong to it, as they stand for no character of their own.
                        $end = $start + 1;

                        while ($end < $count && $codePointsByCodeUnit[$end] === []) {
                            ++$end;
                        }

                        $codePoints = $codePointsByCodeUnit[$start];
                        $group = array_slice($codeUnits, $start, $end - $start);

                        if ($font === null || $group === [] || count($group) === 1) {
                            $uses[$resourceName][$group[0]][] = $codePoints;
                        } else {
                            $charactersByGlyph[$font->key] ??= $this->charactersByGlyph($font);
                            $parts = $this->charactersOfGlyphs($group, $codePoints, $charactersByGlyph[$font->key]);

                            if ($parts === null) {
                                $pending[$resourceName][] = [
                                    'codePoints' => $codePoints,
                                    'glyphs' => array_map(
                                        static fn (int $glyphId): array => ['glyphId' => $glyphId, 'own' => $charactersByGlyph[$font->key][$glyphId][0] ?? null],
                                        $group
                                    ),
                                ];
                            } else {
                                foreach ($parts as [$glyphId, $character]) {
                                    $uses[$resourceName][$glyphId][] = [$character];
                                }
                            }
                        }

                        $start = $end - 1;
                    }
                }
            }
        }

        $usages = [];

        foreach ($uses as $resourceName => $glyphUses) {
            $codePointsByCodeUnit = [];
            $groups = $pending[$resourceName] ?? [];
            $apart = [];
            $claims = [];

            foreach ($glyphUses as $glyphId => $own) {
                $codePointsByCodeUnit[$glyphId] ??= $own[0];
            }

            foreach ($groups as $group) {
                $key = implode(' ', $group['codePoints']);
                $first = $group['glyphs'][0]['glyphId'];
                $claims[$first][$key] = ($claims[$first][$key] ?? 0) + 1;
            }

            // A character keeps its first glyph as long as that is free and its other glyphs show nothing. Taking
            // one apart shows the characters of its glyphs, which can claim a glyph of another, so it is done
            // until nothing changes.
            do {
                $changed = false;

                foreach ($groups as $index => $group) {
                    if (isset($apart[$index])) {
                        continue;
                    }

                    $first = $group['glyphs'][0]['glyphId'];
                    $taken = isset($codePointsByCodeUnit[$first]) && $codePointsByCodeUnit[$first] !== $group['codePoints'];

                    foreach (array_slice($group['glyphs'], 1) as $glyph) {
                        $taken = $taken || isset($codePointsByCodeUnit[$glyph['glyphId']]);
                    }

                    if ((!$taken && count($claims[$first]) < 2) || !self::takeCharactersApart($codePointsByCodeUnit, $group)) {
                        continue;
                    }

                    $apart[$index] = true;
                    $changed = true;
                    $key = implode(' ', $group['codePoints']);

                    if (--$claims[$first][$key] === 0) {
                        unset($claims[$first][$key]);
                    }
                }
            } while ($changed);

            foreach ($groups as $index => $group) {
                if (!isset($apart[$index])) {
                    $codePointsByCodeUnit[$group['glyphs'][0]['glyphId']] ??= $group['codePoints'];
                }
            }

            ksort($codePointsByCodeUnit);
            $usages[$resourceName] = new FontTextUsage(
                $codePointsByCodeUnit,
                $codeUnitByteLengths[$resourceName] ?? 1,
                array_keys($glyphIds[$resourceName])
            );
        }

        return $usages;
    }

    /**
     * The character that each glyph showing one character stands for on its own, or null when they do not make
     * up the character. One that the font or the normalisation took apart into several glyphs, such as é into
     * e and an acute accent, gives each glyph the character the font maps to it when those make up the
     * character, which is so when their canonical form equals the one of the character. The text is found
     * again by composing it, and a glyph which shows a plain letter as well, like the e, does not stand for the
     * accented letter.
     *
     * @param non-empty-list<int> $glyphIds a glyph and those behind it that stand for no character of their own
     * @param list<int> $codePoints
     * @param array<int, list<int>> $charactersByGlyph the characters the font maps to each glyph
     *
     * @return null|list<array{0: int, 1: int}> each glyph with the character it stands for, or null
     */
    private function charactersOfGlyphs(array $glyphIds, array $codePoints, array $charactersByGlyph): ?array
    {
        $candidates = [];

        foreach ($glyphIds as $glyphId) {
            $candidates[] = $charactersByGlyph[$glyphId] ?? [];
        }

        $found = $this->equivalentCharacters($candidates, 0, [], UnicodeNormalization::canonicalForm($codePoints));

        if ($found === null) {
            return null;
        }

        return array_map(static fn (int $glyphId, int $codePoint): array => [$glyphId, $codePoint], $glyphIds, $found);
    }

    /**
     * Lets the glyphs of a character that is not made of the characters of its glyphs stand for the characters
     * the font maps to them. A glyph that another use claimed keeps what it shows. That is the way out for a
     * character whose first glyph is claimed otherwise: ǅ, which a font shows as D and ž, next to a plain D
     * reads Dž, which is the character written as two.
     *
     * @param array<int, list<int>> $characters by glyph
     * @param array{codePoints: list<int>, glyphs: list<array{glyphId: int, own: null|int}>} $group
     *
     * @return bool whether the glyphs show their characters now, which they cannot when one has none
     */
    private static function takeCharactersApart(array &$characters, array $group): bool
    {
        $own = [];

        foreach ($group['glyphs'] as $glyph) {
            if ($glyph['own'] === null) {
                return false;
            }

            $own[$glyph['glyphId']] = $glyph['own'];
        }

        foreach ($own as $glyphId => $character) {
            $characters[$glyphId] ??= [$character];
        }

        return true;
    }

    /**
     * One character of every list in a row, in the canonical form looked for, or null when no row is.
     *
     * @param list<list<int>> $candidates
     * @param list<int> $chosen
     * @param list<int> $target
     *
     * @return null|list<int>
     */
    private function equivalentCharacters(array $candidates, int $index, array $chosen, array $target): ?array
    {
        if ($index === count($candidates)) {
            return UnicodeNormalization::canonicalForm($chosen) === $target ? $chosen : null;
        }

        foreach ($candidates[$index] as $codePoint) {
            $found = $this->equivalentCharacters($candidates, $index + 1, [...$chosen, $codePoint], $target);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * The characters that the font maps to each of its glyphs, the lowest first, without those that show no
     * glyph. The eight lowest count, which tell a glyph apart wherever it can be.
     *
     * @return array<int, list<int>>
     */
    private function charactersByGlyph(TrueTypeFontAsset $font): array
    {
        $characters = [];

        foreach ($font->glyphIdByCodePoint as $codePoint => $glyphId) {
            if (!UnicodeNormalization::isDefaultIgnorable($codePoint)) {
                $characters[$glyphId][] = $codePoint;
            }
        }

        foreach ($characters as $glyphId => $codePoints) {
            sort($codePoints);
            $characters[$glyphId] = array_slice($codePoints, 0, 8);
        }

        return $characters;
    }

    /**
     * The widths of every glyph that is drawn. They are not rounded, because a viewer places the glyphs by
     * them, so they are written with their hundredths where they have them.
     */
    private function buildEmbeddedWidthArray(TrueTypeFontAsset $font, FontTextUsage $usage): string
    {
        $entries = [];
        $glyphIds = $usage->glyphIds();

        sort($glyphIds);

        foreach ($glyphIds as $glyphId) {
            $entries[] = sprintf('%d [%s]', $glyphId, PdfNumber::format($font->widthForGlyphId($glyphId)));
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
