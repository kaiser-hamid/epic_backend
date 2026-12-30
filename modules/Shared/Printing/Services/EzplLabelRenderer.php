<?php

namespace Modules\Shared\Printing\Services;

use Modules\Shared\Printing\Contracts\LabelRenderer;
use Modules\Shared\Printing\Data\FlowedText;
use Modules\Shared\Printing\Enums\LabelCode;
use Modules\Shared\Printing\Exceptions\LabelDesignNotFound;
use Modules\Shared\Printing\Models\BarcodeLabel;

/**
 * Label designs are GoLabel EZPL exports kept in `sh_barcode_labels`, for a 203 dpi (8 dots/mm) GoDEX printer. Each
 * `^Vxx` is replaced with its value, cut to the variable's declared length (`Vxx,length,,jc28`); the variables are
 * `UNPROMPT`, so the printer never waits for input.
 *
 * The printer only justifies variables it fills itself, so centring (`jc..`) is done here: a text field
 * (`A{font},x,y,...,^Vxx`, not rotated) of a centred variable gets the x that centres its value on the label width
 * (`^W`, mm), measured with the CG Triumvirate (Helvetica) widths of the internal fonts A–H (6–30 pt). A value too
 * wide for the label drops to the next smaller font. TrueType fields (`AT`) are centred the same way, but a value too
 * wide for the label prints in a smaller size. Their letters print as wide as Helvetica of the field's height, whatever
 * its width says (seen on the lab label: 26x21 and 20x14 lines). Values are put on one line and line endings are CRLF.
 *
 * A flowed text is broken over its variables' lines by `LabelTextFlow`. When it needs more characters a line than the
 * design declares, the lines' TrueType fields (`AT,x,y,width,height,...,^Vxx`, sizes in dots) shrink in proportion:
 * 18 characters at 36x25 become 24 at 27x18, taking the same width on the label. Other fonts cannot shrink this way.
 *
 * The copy count is the design's `^Cn` setup line (GoDEX: copies of each label), set to the requested copies.
 */
final class EzplLabelRenderer implements LabelRenderer
{
    private const int DOTS_PER_MM = 8;

    private const int SIDE_MARGIN_DOTS = 4;

    /**
     * The printer's physical print origin sits about 2 mm left of the media edge, so text centred on the label
     * width lands 2 mm left of the media centre; this shifts it back (measured on the label printer).
     */
    private const int CENTRE_OFFSET_DOTS = 16;

    /**
     * The smallest TrueType character a flowed text shrinks to (1.5 mm), to stay readable.
     */
    private const int MIN_FLOWED_FONT_DOTS = 12;

    /**
     * The smallest TrueType character the printer takes.
     */
    private const int MIN_TRUE_TYPE_DOTS = 8;

    private const string TRUE_TYPE_FIELD = '/^AT,(-?\d+),(-?\d+),(\d+),(\d+),(.*),\^(V\d{2})$/';

    /**
     * Point size of each internal font.
     */
    private const array FONT_POINTS = ['A' => 6, 'B' => 8, 'C' => 10, 'D' => 12, 'E' => 14, 'F' => 18, 'G' => 24, 'H' => 30];

    /**
     * Helvetica advance widths per 1000 em for printable ASCII (space to `~`).
     */
    private const array CHAR_WIDTHS = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
    ];

    public function __construct(private readonly LabelTextFlow $textFlow) {}

    public function render(LabelCode $label, array $values, int $copies = 1, ?FlowedText $flowedText = null): string
    {
        $design = BarcodeLabel::query()->where('code', $label)->first() ?? throw new LabelDesignNotFound($label);
        $lines = preg_split('/\r?\n/', $design->ezpx) ?: [];
        $labelWidth = $this->labelWidthDots($lines);

        $variables = [];
        foreach ($lines as $line) {
            if (preg_match('/^(V\d{2}),(\d+),[^,]*,j([lcr])/i', $line, $match) === 1 || preg_match('/^(V\d{2}),(\d+),/', $line, $match) === 1) {
                $variables[$match[1]] = ['length' => (int) $match[2], 'centred' => strtolower($match[3] ?? '') === 'c'];
            }
        }

        if ($flowedText !== null) {
            [$lines, $variables, $flowedValues] = $this->flow($flowedText, $lines, $variables);
            $values = [...$values, ...$flowedValues];
        }

        $valueOf = fn (string $variable): string => mb_substr(
            str_replace(["\r", "\n"], ' ', $values[$variable] ?? ''),
            0,
            $variables[$variable]['length'] ?? PHP_INT_MAX,
        );

        $lines = array_map(function (string $line) use ($values, $variables, $valueOf, $labelWidth, $copies): string {
            if (preg_match('/^\^C\d+$/', $line) === 1) {
                return '^C'.max(1, $copies);
            }

            $isCentredText = preg_match('/^A([A-H]),(-?\d+),(-?\d+),(\d+),(\d+),(\d+),(0[^,]*),\^(V\d{2})$/', $line, $field) === 1
                && array_key_exists($field[8], $values)
                && ($variables[$field[8]]['centred'] ?? false)
                && $labelWidth !== null;

            if ($isCentredText) {
                return $this->centredText($field, $valueOf($field[8]), $labelWidth);
            }

            $isCentredTrueType = preg_match(self::TRUE_TYPE_FIELD, $line, $field) === 1
                && preg_match('/^\d+,0[^,]*,[^,]*,0$/', $field[5]) === 1
                && array_key_exists($field[6], $values)
                && ($variables[$field[6]]['centred'] ?? false)
                && $labelWidth !== null;

            if ($isCentredTrueType) {
                return $this->centredTrueType($field, $valueOf($field[6]), $labelWidth);
            }

            return preg_replace_callback(
                '/\^(V\d{2})/',
                fn (array $match): string => array_key_exists($match[1], $values) ? $valueOf($match[1]) : $match[0],
                $line,
            ) ?? $line;
        }, $lines);

        return implode("\r\n", $lines);
    }

    /**
     * Breaks the text over the lines the design has, giving those lines a longer length and a smaller font when needed.
     *
     * @param  list<string>  $lines
     * @param  array<string, array{length: int, centred: bool}>  $variables
     * @return array{0: list<string>, 1: array<string, array{length: int, centred: bool}>, 2: array<string, string>}
     */
    private function flow(FlowedText $flowedText, array $lines, array $variables): array
    {
        $flowed = array_values(array_filter($flowedText->variables, fn (string $variable): bool => isset($variables[$variable])));
        if ($flowed === []) {
            return [$lines, $variables, []];
        }

        $lengths = array_map(fn (string $variable): int => $variables[$variable]['length'], $flowed);
        $fit = $this->textFlow->fit($flowedText->text, $lengths, $this->maxExtraLength($lines, array_combine($flowed, $lengths)));

        $lines = array_map(function (string $line) use ($flowed, $variables, $fit): string {
            if (preg_match(self::TRUE_TYPE_FIELD, $line, $field) !== 1 || ! in_array($field[6], $flowed, true)) {
                return $line;
            }

            [, $x, $y, $width, $height, $settings, $variable] = $field;
            $length = $variables[$variable]['length'];
            $shrink = fn (string $dots): int => intdiv((int) $dots * $length, max(1, $length + $fit['extra']));

            return "AT,{$x},{$y},{$shrink($width)},{$shrink($height)},{$settings},^{$variable}";
        }, $lines);

        foreach ($flowed as $variable) {
            $variables[$variable]['length'] += $fit['extra'];
        }

        return [$lines, $variables, array_combine($flowed, $fit['lines'])];
    }

    /**
     * The characters every flowed line can gain before its font gets smaller than the minimum; none unless all of them
     * are TrueType fields.
     *
     * @param  list<string>  $lines
     * @param  array<string, int>  $lengths  keyed by variable
     */
    private function maxExtraLength(array $lines, array $lengths): int
    {
        $extras = [];
        foreach ($lines as $line) {
            if (preg_match(self::TRUE_TYPE_FIELD, $line, $field) === 1 && isset($lengths[$field[6]])) {
                $length = $lengths[$field[6]];
                $extras[$field[6]] = intdiv($length * min((int) $field[3], (int) $field[4]), self::MIN_FLOWED_FONT_DOTS) - $length;
            }
        }

        return count($extras) === count($lengths) ? max(0, min($extras)) : 0;
    }

    /**
     * @param  array<int, string>  $field  the matched text command: font, x, y, x_mul, y_mul, gap, rotation, variable
     */
    private function centredText(array $field, string $value, int $labelWidth): string
    {
        [, $font, , $y, $xMultiplier, $yMultiplier, $gap, $rotation] = $field;
        $available = $labelWidth - 2 * self::SIDE_MARGIN_DOTS;

        $width = $this->textWidth($value, $font, (int) $xMultiplier, (int) $gap);
        while ($width > $available && $font > 'A') {
            $font = chr(ord($font) - 1);
            $width = $this->textWidth($value, $font, (int) $xMultiplier, (int) $gap);
        }

        return "A{$font},{$this->centredX($width, $labelWidth)},{$y},{$xMultiplier},{$yMultiplier},{$gap},{$rotation},{$value}";
    }

    /**
     * @param  array<int, string>  $field  the matched `TRUE_TYPE_FIELD`: x, y, width, height, settings (gap first), variable
     */
    private function centredTrueType(array $field, string $value, int $labelWidth): string
    {
        [, , $y, $designWidth, $designHeight, $settings] = $field;
        $available = $labelWidth - 2 * self::SIDE_MARGIN_DOTS;
        $gaps = (int) $settings * max(0, strlen($value) - 1);
        $widthAt = fn (int $height): int => (int) ceil($this->ems($value) * $height) + $gaps;

        $height = (int) $designHeight;
        while ($widthAt($height) > $available && $height > self::MIN_TRUE_TYPE_DOTS) {
            $height--;
        }

        $fontWidth = max(self::MIN_TRUE_TYPE_DOTS, intdiv((int) $designWidth * $height, max(1, (int) $designHeight)));

        return "AT,{$this->centredX($widthAt($height), $labelWidth)},{$y},{$fontWidth},{$height},{$settings},{$value}";
    }

    private function centredX(int $width, int $labelWidth): int
    {
        return max(0, intdiv($labelWidth - $width, 2) + self::CENTRE_OFFSET_DOTS);
    }

    private function textWidth(string $value, string $font, int $xMultiplier, int $gap): int
    {
        $em = self::FONT_POINTS[$font] * self::DOTS_PER_MM * 25.4 / 72;

        return (int) ceil(($this->ems($value) * $em + $gap * max(0, strlen($value) - 1)) * max(1, $xMultiplier));
    }

    /**
     * The width of a text in Helvetica, in ems.
     */
    private function ems(string $value): float
    {
        $units = 0;
        foreach (str_split($value) as $character) {
            $units += self::CHAR_WIDTHS[ord($character) - 32] ?? 556;
        }

        return $units / 1000;
    }

    /**
     * @param  list<string>  $lines
     */
    private function labelWidthDots(array $lines): ?int
    {
        foreach ($lines as $line) {
            if (preg_match('/^\^W(\d+)/', $line, $match) === 1) {
                return (int) $match[1] * self::DOTS_PER_MM;
            }
        }

        return null;
    }
}
