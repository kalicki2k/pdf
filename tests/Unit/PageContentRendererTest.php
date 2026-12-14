<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\Internal\Document\DocumentDefinitionBuilder;
use Kalle\Pdf\Internal\Writer\PageContentRenderer;
use Kalle\Pdf\Internal\Writer\PageResourcePlanner;
use Kalle\Pdf\Internal\Writer\ResourceRegistry;
use Kalle\Pdf\LineStyle;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

final class PageContentRendererTest extends TestCase
{
    public function testRendererBuildsContentStreamFromSemanticOperationData(): void
    {
        $document = new Document();
        $page = $document->addPage();
        $page->drawText('Value \\ (test)', 50, 780);
        $page->drawLine(50, 770, 150, 770, 1.5);
        $page->drawRect(50, 700, 120, 40, 2.0);
        $page->drawImage($this->jpegFixturePath(), 50, 600, 120, 60);
        $definition = (new DocumentDefinitionBuilder())->build($document);

        $resources = new ResourceRegistry();
        (new PageResourcePlanner($definition->imageAssets()))->plan($definition->pages()[0], $resources);

        $contentStream = (new PageContentRenderer())->render($definition->pages()[0], $resources);

        self::assertStringContainsString("BT\n/F1 12 Tf\n50 780 Td\n(Value \\\\ \\(test\\)) Tj\nET", $contentStream);
        self::assertStringContainsString("q\n1.5 w\n50 770 m\n150 770 l\nS\nQ", $contentStream);
        self::assertStringContainsString("q\n2 w\n50 700 120 40 re\nS\nQ", $contentStream);
        self::assertStringContainsString("q\n120 0 0 60 50 600 cm\n/Im1 Do\nQ", $contentStream);
    }

    public function testRendererBuildsColoredTextAndRectanglePaintOperatorsFromSemanticData(): void
    {
        $document = new Document();
        $page = $document->addPage();
        $page->drawText('Alert', 50, 780, 12.0, TextOptions::withColor(Color::rgb(255, 0, 0)));
        $page->drawLine(50, 760, 150, 760, 1.5, LineStyle::withColor(Color::rgb(0, 128, 255)));
        $page->drawRect(50, 700, 120, 40, 2.0, RectangleStyle::strokeAndFill(
            Color::rgb(255, 255, 0),
            Color::rgb(0, 0, 255)
        ));
        $definition = (new DocumentDefinitionBuilder())->build($document);

        $resources = new ResourceRegistry();
        (new PageResourcePlanner($definition->imageAssets()))->plan($definition->pages()[0], $resources);

        $contentStream = (new PageContentRenderer())->render($definition->pages()[0], $resources);

        self::assertStringContainsString("q\n1 0 0 rg\nBT\n/F1 12 Tf\n50 780 Td\n(Alert) Tj\nET\nQ", $contentStream);
        self::assertStringContainsString("q\n1.5 w\n0 0.5 1 RG\n50 760 m\n150 760 l\nS\nQ", $contentStream);
        self::assertStringContainsString("q\n2 w\n0 0 1 RG\n1 1 0 rg\n50 700 120 40 re\nB\nQ", $contentStream);
    }

    private function jpegFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/images/sample.jpg';
    }
}
