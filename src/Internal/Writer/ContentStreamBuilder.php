<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Writer;

use Kalle\Pdf\Color;
use Kalle\Pdf\Internal\Text\EncodedText;

final class ContentStreamBuilder
{
    /** @var list<string> */
    private array $lines = [];

    public function saveGraphicsState(): void
    {
        $this->lines[] = 'q';
    }

    public function restoreGraphicsState(): void
    {
        $this->lines[] = 'Q';
    }

    public function beginText(): void
    {
        $this->lines[] = 'BT';
    }

    public function endText(): void
    {
        $this->lines[] = 'ET';
    }

    public function setFont(string $resourceName, float $fontSize): void
    {
        $this->lines[] = sprintf('/%s %s Tf', $resourceName, PdfNumber::format($fontSize));
    }

    public function setStrokingColor(Color $color): void
    {
        $this->lines[] = sprintf(
            '%s %s %s RG',
            self::formatColorChannel($color->red()),
            self::formatColorChannel($color->green()),
            self::formatColorChannel($color->blue())
        );
    }

    public function setNonStrokingColor(Color $color): void
    {
        $this->lines[] = sprintf(
            '%s %s %s rg',
            self::formatColorChannel($color->red()),
            self::formatColorChannel($color->green()),
            self::formatColorChannel($color->blue())
        );
    }

    public function setLineWidth(float $width): void
    {
        $this->lines[] = sprintf('%s w', PdfNumber::format($width));
    }

    public function setCharacterSpacing(float $spacing): void
    {
        $this->lines[] = sprintf('%s Tc', PdfNumber::format($spacing));
    }

    public function moveTextPosition(float $x, float $y): void
    {
        $this->lines[] = sprintf('%s %s Td', PdfNumber::format($x), PdfNumber::format($y));
    }

    public function moveTo(float $x, float $y): void
    {
        $this->lines[] = sprintf('%s %s m', PdfNumber::format($x), PdfNumber::format($y));
    }

    public function concatenateMatrix(float $a, float $b, float $c, float $d, float $e, float $f): void
    {
        $this->lines[] = sprintf(
            '%s %s %s %s %s %s cm',
            PdfNumber::format($a),
            PdfNumber::format($b),
            PdfNumber::format($c),
            PdfNumber::format($d),
            PdfNumber::format($e),
            PdfNumber::format($f)
        );
    }

    public function lineTo(float $x, float $y): void
    {
        $this->lines[] = sprintf('%s %s l', PdfNumber::format($x), PdfNumber::format($y));
    }

    public function appendRectangle(float $x, float $y, float $width, float $height): void
    {
        $this->lines[] = sprintf(
            '%s %s %s %s re',
            PdfNumber::format($x),
            PdfNumber::format($y),
            PdfNumber::format($width),
            PdfNumber::format($height)
        );
    }

    /**
     * Glyphs that follow their advance widths are shown as one string. Otherwise a text array with numbers
     * moves the pen between the strings: kerning tightens a gap, a placement shifts a glyph alone. The numbers
     * are thousandths of the font size, which are the units of the adjustments, and are subtracted from the
     * pen position, which is why they carry the opposite sign.
     */
    public function showEncodedText(EncodedText $encodedText): void
    {
        if (!$encodedText->hasAdjustments()) {
            $this->lines[] = $encodedText->isHexEncoded()
                ? sprintf('<%s> Tj', strtoupper(bin2hex($encodedText->bytes())))
                : sprintf('(%s) Tj', PdfLiteralString::escape($encodedText->bytes()));

            return;
        }

        $kerning = $encodedText->kerning();
        $offsets = $encodedText->offsets();
        $hexEncoded = $encodedText->isHexEncoded();
        $byteLength = $encodedText->codeUnitByteLength();
        $elements = [];
        $run = '';
        $previousKerning = 0.0;
        $previousOffset = 0.0;

        foreach ($encodedText->codeUnits() as $index => $codeUnit) {
            $move = $previousKerning + $offsets[$index] - $previousOffset;

            if (abs($move) >= 0.005) {
                if ($run !== '') {
                    $elements[] = self::string($run, $hexEncoded);
                    $run = '';
                }

                $elements[] = PdfNumber::format(-$move);
            }

            $run .= pack($byteLength === 2 ? 'n' : 'C', $codeUnit);
            $previousKerning = $kerning[$index];
            $previousOffset = $offsets[$index];
        }

        if ($run !== '') {
            $elements[] = self::string($run, $hexEncoded);
        }

        // A shifted glyph must not move the text that follows, so the pen returns to the end of the advances.
        if (abs($previousOffset) >= 0.005) {
            $elements[] = PdfNumber::format($previousOffset);
        }

        $this->lines[] = sprintf('[%s] TJ', implode(' ', $elements));
    }

    public function stroke(): void
    {
        $this->lines[] = 'S';
    }

    public function fill(): void
    {
        $this->lines[] = 'f';
    }

    public function fillAndStroke(): void
    {
        $this->lines[] = 'B';
    }

    public function drawExternalObject(string $resourceName): void
    {
        $this->lines[] = sprintf('/%s Do', $resourceName);
    }

    public function build(): string
    {
        if ($this->lines === []) {
            return '';
        }

        return implode("\n", $this->lines) . "\n";
    }

    private static function formatColorChannel(int $value): string
    {
        return PdfNumber::format(round($value / 255, 4));
    }

    /**
     * The glyphs since the last move of the pen, as one string of a text array.
     */
    private static function string(string $bytes, bool $hexEncoded): string
    {
        return $hexEncoded ? '<' . strtoupper(bin2hex($bytes)) . '>' : '(' . PdfLiteralString::escape($bytes) . ')';
    }
}
