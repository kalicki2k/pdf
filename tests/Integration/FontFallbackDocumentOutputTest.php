<?php

declare(strict_types=1);

namespace Kalle\Pdf\Tests\Integration;

use Kalle\Pdf\Color;
use Kalle\Pdf\Document;
use Kalle\Pdf\Exception\UnsupportedTextException;
use Kalle\Pdf\Table;
use Kalle\Pdf\TableCell;
use Kalle\Pdf\TableColumn;
use Kalle\Pdf\TableOptions;
use Kalle\Pdf\TableRow;
use Kalle\Pdf\Tests\Support\TrueTypeFixture;
use Kalle\Pdf\TextBlockOptions;
use Kalle\Pdf\TextOptions;
use Kalle\Pdf\UnsupportedTextBehavior;
use PHPUnit\Framework\TestCase;

final class FontFallbackDocumentOutputTest extends TestCase
{
    private const string NOTO_MONO = __DIR__ . '/../Fixtures/fonts/NotoMono-Regular.ttf';

    protected function tearDown(): void
    {
        TrueTypeFixture::removeWrittenFiles();
    }

    public function testOutputEmbedsTheFallbackFontOnlyWithTheCharactersItTook(): void
    {
        $document = new Document();
        $document->registerFallbackFont(self::NOTO_MONO);
        $document->addPage()->drawText('Kunde Виктор', 50, 780);

        $output = $document->output();

        self::assertMatchesRegularExpression('/\/Resources << \/Font << \/F1 \d+ 0 R \/F2 \d+ 0 R >> >>/', $output);
        self::assertStringContainsString("(Kunde ) Tj\n/F2 12 Tf\n<000100020003000600040005> Tj\n", $output);
        self::assertStringContainsString(
            "<0001> <0412>\n<0002> <0438>\n<0003> <043A>\n<0004> <043E>\n<0005> <0440>\n<0006> <0442>\n",
            $output
        );
        self::assertSame(1, substr_count($output, '/Subtype /Type0'));
        self::assertSame(1, substr_count($output, '/FontFile2'));
        self::assertSame($output, $document->output());
    }

    public function testOutputMeasuresFallbackCharactersWithTheirOwnFont(): void
    {
        $document = new Document();
        $document->registerFallbackFont(self::NOTO_MONO);

        // Helvetica 'A' is 667 wide, Noto Mono 'Ł' is 600.09765625 wide: 15.205171875 at 12 points.
        self::assertEqualsWithDelta(15.205171875, $document->measureTextWidth('AŁ', 12.0), 0.0001);
        self::assertEqualsWithDelta(15.405171875, $document->measureTextWidth('AŁ', 12.0, TextOptions::withCharacterSpacing(0.2)), 0.0001);
    }

    public function testOutputTakesEmojiFromAFormat12FallbackFont(): void
    {
        $document = new Document();
        $document->registerFallbackFont(TrueTypeFixture::write('emoji', [0x1F600 => 1], [500, 600], 1000, [12]));
        $document->addPage()->drawText("Hallo \u{1F600}", 50, 780);

        $output = $document->output();

        self::assertStringContainsString("(Hallo ) Tj\n/F2 12 Tf\n<0001> Tj\n", $output);
        self::assertStringContainsString("<0001> <D83DDE00>\n", $output);
    }

    public function testOutputReplacesUnsupportedCharactersWhenConfigured(): void
    {
        $document = new Document();
        $document->registerFallbackFont(self::NOTO_MONO);
        $document->setUnsupportedTextBehavior(UnsupportedTextBehavior::Replace);
        $document->addPage()->drawText("A中B\u{1F600}", 50, 780);

        $output = $document->output();

        // Neither font has the Han character or the emoji, so both become U+FFFD from Noto Mono.
        self::assertStringContainsString("(A) Tj\n/F2 12 Tf\n<0001> Tj\n/F1 12 Tf\n(B) Tj\n/F2 12 Tf\n<0001> Tj\n", $output);
        self::assertStringContainsString("<0001> <FFFD>\n", $output);
    }

    public function testOutputStillFailsForUnsupportedCharactersByDefault(): void
    {
        $document = new Document();
        $document->registerFallbackFont(self::NOTO_MONO);
        $document->addPage()->drawText('A中B', 50, 780);

        $this->expectException(UnsupportedTextException::class);
        $this->expectExceptionMessage('not covered by font "Helvetica" or any of the 1 registered fallback fonts');

        $document->output();
    }

    public function testTextBlocksAndTablesWrapAndRenderFallbackCharacters(): void
    {
        $document = new Document();
        $document->registerFallbackFont(self::NOTO_MONO);
        $page = $document->addPage();

        // Every 'Ł' is 7.2 wide, so two of them plus the space fit into 27 while three do not.
        $result = $page->drawTextBlock('Ł Ł Ł', 50, 780, 27.0);
        $page->drawTable(
            Table::withColumns(TableColumn::flex(1))
                ->withHeader(TableRow::of(TableCell::text('Ж')))
                ->withRows(TableRow::of(TableCell::text('A'))),
            50,
            700,
            100.0,
            TableOptions::default()->withHeaderCellOptions(
                new TextBlockOptions(characterSpacing: 0.2, underline: true)
            )
        );

        $output = $document->output();

        self::assertSame(2, $result->lineCount());
        self::assertStringContainsString("<0001> Tj\n/F2 12 Tf\n( ) Tj\n/F1 12 Tf\n<0001> Tj\n", $output);
        self::assertStringContainsString("<0001> <0141>\n", $output);
        self::assertStringContainsString("q\n0.2 Tc\nBT\n/F1 12 Tf\n", $output);
        // The header baseline is 12 below the row top at 700; the Helvetica underline sits 1.2 below that.
        self::assertStringContainsString("50 686.8 7.2 0.6 re\nf\nQ\n", $output);
    }

    public function testOutputWritesCharacterSpacingAndDecorationsForPageText(): void
    {
        $document = new Document();
        $document->addPage()->drawText(
            'Hi',
            50,
            780,
            12.0,
            TextOptions::withColor(Color::rgb(255, 0, 0))->andCharacterSpacing(0.2)->andUnderline()
        );

        $output = $document->output();

        self::assertStringContainsString(
            "q\n1 0 0 rg\n0.2 Tc\nBT\n/F1 12 Tf\n50 780 Td\n(Hi) Tj\nET\n50 778.8 11.53 0.6 re\nf\nQ\n",
            $output
        );
    }

    public function testOutputIgnoresEmptyText(): void
    {
        $document = new Document();
        $document->addPage()->drawText('', 50, 780, 12.0, TextOptions::withUnderline());

        $output = $document->output();

        self::assertStringNotContainsString('() Tj', $output);
        self::assertStringNotContainsString('/Font', $output);
    }

    public function testAppendingADocumentKeepsItsFallbackFonts(): void
    {
        $source = new Document();
        $source->registerFallbackFont(TrueTypeFixture::write('cjk', [0x4E2D => 1], [500, 600]));
        $source->addPage()->drawText('A中B', 50, 780);

        $target = new Document();
        $target->addPage()->drawText('Target', 50, 780);
        $target->appendDocument($source);

        $output = $target->output();

        self::assertStringContainsString("(A) Tj\n/F2 12 Tf\n<0001> Tj\n/F1 12 Tf\n(B) Tj\n", $output);
        self::assertStringContainsString("<0001> <4E2D>\n", $output);
    }
}
