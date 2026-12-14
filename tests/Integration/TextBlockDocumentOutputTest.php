<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\TextAlignment;
use Kalle\Pdf\TextBlockOptions;
use PHPUnit\Framework\TestCase;

final class TextBlockDocumentOutputTest extends TestCase
{
    public function testOutputSupportsRepresentativeWrappedTextBlocks(): void
    {
        $document = (new Document())
            ->setTitle('Text block demo')
            ->setAuthor('kalle/pdf tests');
        $page = $document->addPage();
        $page->drawTextBlock('Left aligned wrapped block', 50, 780, 70);
        $page->drawTextBlock('Center', 50, 700, 100, new TextBlockOptions(alignment: TextAlignment::Center));
        $page->drawTextBlock("Right\nAligned", 50, 650, 100, new TextBlockOptions(alignment: TextAlignment::Right));

        $output = $document->output();

        self::assertSame($output, $document->output());
        self::assertStringStartsWith('%PDF-', $output);
        self::assertStringContainsString('/Title (Text block demo)', $output);
        self::assertStringContainsString('/Author (kalle/pdf tests)', $output);
        self::assertStringContainsString("50 780 Td\n(Left aligned) Tj", $output);
        self::assertStringContainsString("50 765.6 Td\n(wrapped) Tj", $output);
        self::assertStringContainsString("50 751.2 Td\n(block) Tj", $output);
        self::assertStringContainsString("81.99 700 Td\n(Center) Tj", $output);
        self::assertStringContainsString("121.99 650 Td\n(Right) Tj", $output);
        self::assertStringContainsString("109.98 635.6 Td\n(Aligned) Tj", $output);
        self::assertStringEndsWith('%%EOF', $output);
    }
}
