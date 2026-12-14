<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\PageSize;
use PHPUnit\Framework\TestCase;

final class VectorDocumentOutputTest extends TestCase
{
    public function testOutputMatchesDeterministicVectorFixture(): void
    {
        $document = new Document();

        $firstPage = $document->addPage();
        $firstPage->drawText('Vector demo', 50, 780);
        $firstPage->drawLine(50, 770, 180, 770, 1.5);
        $firstPage->drawRect(50, 700, 120, 40, 2.0);

        $secondPage = $document->addPage(new PageSize(300.0, 500.0));
        $secondPage->drawLine(30, 450, 240, 450, 3.0);
        $secondPage->drawText('Second page', 40, 420, 16);

        $expectedOutput = file_get_contents(__DIR__ . '/../Fixtures/vector-document.pdf');

        self::assertNotFalse($expectedOutput);
        self::assertSame(rtrim($expectedOutput, "\r\n"), $document->output());
    }
}
