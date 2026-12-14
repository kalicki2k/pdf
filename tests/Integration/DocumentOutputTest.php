<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Document;
use Kalle\Pdf\PageSize;
use PHPUnit\Framework\TestCase;

final class DocumentOutputTest extends TestCase
{
    public function testOutputMatchesDeterministicTwoPageFixture(): void
    {
        $document = new Document();
        $document->addPage();
        $document->addPage(new PageSize(300.0, 500.0));

        $expectedOutput = file_get_contents(__DIR__ . '/../Fixtures/two-page-document.pdf');

        self::assertNotFalse($expectedOutput);
        self::assertSame(rtrim($expectedOutput, "\r\n"), $document->output());
    }
}
