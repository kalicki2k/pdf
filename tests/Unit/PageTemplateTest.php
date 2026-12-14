<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Unit;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\FlowRegion;
use Kalle\Pdf\Font;
use Kalle\Pdf\LineStyle;
use Kalle\Pdf\Padding;
use Kalle\Pdf\Page;
use Kalle\Pdf\PageTemplate;
use Kalle\Pdf\RectangleStyle;
use Kalle\Pdf\Table;
use Kalle\Pdf\TableCell;
use Kalle\Pdf\TableColumn;
use Kalle\Pdf\TableFlowPlan;
use Kalle\Pdf\TableRow;
use Kalle\Pdf\TextBlockOptions;
use Kalle\Pdf\TextFlowPlan;
use Kalle\Pdf\TextOptions;
use PHPUnit\Framework\TestCase;

final class PageTemplateTest extends TestCase
{
    public function testDefaultPageTemplateIsAppliedToNewlyAddedPages(): void
    {
        $document = (new Document())->setDefaultPageTemplate($this->headerTemplate());

        $document->addPage();
        $output = $document->output();

        self::assertSame(1, substr_count($output, '(Template Header) Tj'));
        self::assertStringContainsString("q\n0.75 w\n0 0 1 RG\n50 810 m\n545.28 810 l\nS\nQ", $output);
    }

    public function testDefaultPageTemplateDoesNotRetroactivelyAffectExistingPages(): void
    {
        $document = new Document();
        $document->addPage();
        $document->setDefaultPageTemplate($this->headerTemplate());
        $document->addPage();

        $output = $document->output();

        self::assertSame(2, $document->pageCount());
        self::assertSame(1, substr_count($output, '(Template Header) Tj'));
        self::assertSame(1, substr_count($output, "q\n0.75 w\n0 0 1 RG\n50 810 m\n545.28 810 l\nS\nQ"));
    }

    public function testDefaultPageTemplateIsAppliedToFlowCreatedPages(): void
    {
        $document = (new Document())->setDefaultPageTemplate($this->headerTemplate());
        $startPage = $document->addPage();

        $result = $document->flowTextBlock(
            'Alpha Beta Gamma Delta',
            $startPage,
            TextFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 45, 28.8),
                continuation: FlowRegion::of(50, 780, 45, 28.8)
            )
        );
        $output = $document->output();

        self::assertSame(2, $result->pagesUsed());
        self::assertSame(1, $result->pagesCreated());
        self::assertSame(2, substr_count($output, '(Template Header) Tj'));
        self::assertSame(2, substr_count($output, "q\n0.75 w\n0 0 1 RG\n50 810 m\n545.28 810 l\nS\nQ"));
    }

    public function testDefaultPageTemplateIsAppliedToTableFlowCreatedPages(): void
    {
        $document = (new Document())->setDefaultPageTemplate($this->headerTemplate());
        $startPage = $document->addPage();

        $result = $document->flowTable(
            Table::withColumns(TableColumn::flex(1))
                ->withRows(
                    TableRow::of(TableCell::text('Row 1')),
                    TableRow::of(TableCell::text('Row 2'))
                ),
            $startPage,
            TableFlowPlan::withRegions(
                first: FlowRegion::of(50, 780, 100, 26.4),
                continuation: FlowRegion::of(50, 780, 100, 26.4)
            )
        );
        $output = $document->output();

        self::assertSame(2, $result->pagesUsed());
        self::assertSame(1, $result->pagesCreated());
        self::assertSame(2, substr_count($output, '(Template Header) Tj'));
        self::assertSame(2, substr_count($output, "q\n0.75 w\n0 0 1 RG\n50 810 m\n545.28 810 l\nS\nQ"));
    }

    public function testDefaultPageTemplateSupportsEmbeddedFonts(): void
    {
        $document = new Document();
        $font = $document->registerFont($this->ttfFixturePath());
        $document->setDefaultPageTemplate(new class ($font) implements PageTemplate {
            public function __construct(private readonly Font $font) {}

            public function apply(Page $page): void
            {
                $page->drawText('Embedded Header', 50, 810, 12.0, TextOptions::withFont($this->font));
            }
        });

        $document->addPage();
        $document->addPage();
        $output = $document->output();

        self::assertStringContainsString('/Subtype /Type0', $output);
        self::assertSame(2, preg_match_all('/<[0-9A-F]+> Tj/', $output));
    }

    public function testDefaultPageTemplateSupportsExistingStylingPaths(): void
    {
        $document = (new Document())->setDefaultPageTemplate(new class () implements PageTemplate {
            public function apply(Page $page): void
            {
                $page->drawRect(
                    40,
                    790,
                    120,
                    26,
                    1.0,
                    RectangleStyle::strokeAndFill(Color::rgb(250, 250, 210), Color::rgb(200, 0, 0))
                );
                $page->drawText(
                    'Styled Header',
                    50,
                    800,
                    12.0,
                    TextOptions::withColor(Color::rgb(0, 0, 255))
                );
                $page->drawLine(40, 786, 160, 786, 1.0, LineStyle::withColor(Color::rgb(0, 128, 0)));
            }
        });

        $document->addPage();
        $output = $document->output();

        self::assertStringContainsString("q\n1 w\n0.78 0 0 RG\n0.98 0.98 0.82 rg\n40 790 120 26 re\nB\nQ", $output);
        self::assertStringContainsString("q\n0 0 1 rg\nBT\n/F1 12 Tf\n50 800 Td\n(Styled Header) Tj\nET\nQ", $output);
        self::assertStringContainsString("q\n1 w\n0 0.5 0 RG\n40 786 m\n160 786 l\nS\nQ", $output);
    }

    public function testDefaultPageTemplateIsDeterministicForIdenticalInput(): void
    {
        $firstDocument = (new Document())->setDefaultPageTemplate($this->headerTemplate());
        $firstDocument->addPage();
        $firstDocument->addPage();

        $secondDocument = (new Document())->setDefaultPageTemplate($this->headerTemplate());
        $secondDocument->addPage();
        $secondDocument->addPage();

        self::assertSame($firstDocument->output(), $secondDocument->output());
    }

    private function headerTemplate(): PageTemplate
    {
        return new class () implements PageTemplate {
            public function apply(Page $page): void
            {
                $page->drawText(
                    'Template Header',
                    50,
                    820,
                    12.0,
                    TextOptions::withColor(Color::rgb(220, 20, 60))
                );
                $page->drawLine(50, 810, 545.28, 810, 0.75, LineStyle::withColor(Color::rgb(0, 0, 255)));
                $page->drawTextBlock(
                    'Static note',
                    50,
                    796,
                    90,
                    new TextBlockOptions(
                        color: Color::rgb(0, 90, 0),
                        padding: Padding::uniform(4.0),
                        boxStyle: RectangleStyle::fill(Color::rgb(245, 245, 245))
                    )
                );
            }
        };
    }

    private function ttfFixturePath(): string
    {
        return __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';
    }
}
