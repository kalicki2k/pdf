<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\PageSize;
use PHPUnit\Framework\TestCase;

final class TextDocumentOutputTest extends TestCase
{
    public function testOutputMatchesDeterministicTextFixture(): void
    {
        $document = new Document();
        $firstPage = $document->addPage();
        $firstPage->drawText('Hello World', 50, 780);
        $firstPage->drawText('Escaped: \\ ( )', 50, 760, 14);

        $secondPage = $document->addPage(new PageSize(300.0, 500.0));
        $secondPage->drawText('Second page', 40, 460, 16);

        $expectedOutput = file_get_contents(__DIR__ . '/../Fixtures/text-document.pdf');

        self::assertNotFalse($expectedOutput);
        self::assertSame(rtrim($expectedOutput, "\r\n"), $document->output());
    }
}
