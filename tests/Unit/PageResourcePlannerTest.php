<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Document;
use Kalle\Pdf\Internal\Document\DocumentDefinitionBuilder;
use Kalle\Pdf\Internal\Text\FontReference;
use Kalle\Pdf\Internal\Writer\PageResourcePlanner;
use Kalle\Pdf\Internal\Writer\ResourceRegistry;
use PHPUnit\Framework\TestCase;

final class PageResourcePlannerTest extends TestCase
{
    public function testPlannerCollectsFontAndImageResourcesForPageOperations(): void
    {
        $document = new Document();
        $page = $document->addPage();
        $page->drawText('Hello', 50, 780);
        $page->drawImage($this->jpegFixturePath(), 10, 20, 100, 50);
        $definition = (new DocumentDefinitionBuilder())->build($document);

        $resources = new ResourceRegistry();
        $usage = (new PageResourcePlanner($definition->imageAssets()))->plan($definition->pages()[0], $resources);

        self::assertCount(1, $usage->fonts());
        self::assertSame('base:Helvetica', $usage->fonts()[0]->key());
        self::assertSame('F1', $resources->fontResourceName(FontReference::helvetica()));
        self::assertCount(1, $usage->images());
        self::assertSame('Im1', $resources->imageResourceName($usage->images()[0]));
    }

    public function testPlannerDeduplicatesRepeatedResourcesOnSamePage(): void
    {
        $document = new Document();
        $page = $document->addPage();
        $page->drawText('First', 50, 780);
        $page->drawText('Second', 50, 760, 18);
        $page->drawImage($this->jpegFixturePath(), 10, 20, 100, 50);
        $page->drawImage($this->jpegFixturePath(), 20, 30, 120, 60);
        $definition = (new DocumentDefinitionBuilder())->build($document);

        $resources = new ResourceRegistry();
        $usage = (new PageResourcePlanner($definition->imageAssets()))->plan($definition->pages()[0], $resources);

        self::assertCount(1, $usage->fonts());
        self::assertCount(1, $usage->images());
        self::assertCount(1, $resources->fonts());
        self::assertCount(1, $resources->images());
    }

    private function jpegFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/images/sample.jpg';
    }
}
