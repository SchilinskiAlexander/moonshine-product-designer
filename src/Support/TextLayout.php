<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Support;

/**
 * Setzt einen Textrahmen wie der Editor (resources/editor/designer.js, layoutText):
 * Text füllt den Rahmen (größte Schrift, bei der alle Zeilen passen), Zeilenhöhe 1,2,
 * Block senkrecht mittig, Zeilen nach Ausrichtung, ohne Unterschneidung. Maße in mm.
 */
final class TextLayout
{
    public const float LINE_HEIGHT = 1.2;

    /**
     * @param  array<string, mixed>  $element  x, y, width, height, text, align
     * @param  array{upm: int, ascender: int, descender: int, fallback: int, advances: array<int, int>}  $metrics
     * @return array{font_size: float, lines: list<array{text: string, x: float, baseline: float, width: float}>}
     */
    public static function layout(array $element, array $metrics): array
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", (string) ($element['text'] ?? '')));
        $upm = max(1, $metrics['upm']);
        $widthsEm = array_map(static function (string $line) use ($metrics, $upm): float {
            $units = 0;

            foreach (mb_str_split($line) as $char) {
                $units += $metrics['advances'][mb_ord($char)] ?? $metrics['fallback'];
            }

            return $units / $upm;
        }, $lines);

        [$x, $y, $width, $height] = [(float) $element['x'], (float) $element['y'], (float) $element['width'], (float) $element['height']];
        $count = \count($lines);
        $fontSize = $height / ($count * self::LINE_HEIGHT);
        $widest = max($widthsEm);

        if ($widest > 0) {
            $fontSize = min($fontSize, $width / $widest);
        }

        $top = $y + ($height - $count * self::LINE_HEIGHT * $fontSize) / 2;
        $shift = ($metrics['ascender'] + $metrics['descender']) / 2 / $upm * $fontSize;
        $result = [];

        foreach ($lines as $i => $line) {
            $lineWidth = $widthsEm[$i] * $fontSize;
            $result[] = [
                'text' => $line,
                'x' => match ($element['align'] ?? 'center') {
                    'left' => $x,
                    'right' => $x + $width - $lineWidth,
                    default => $x + ($width - $lineWidth) / 2,
                },
                'baseline' => $top + ($i + 0.5) * self::LINE_HEIGHT * $fontSize + $shift,
                'width' => $lineWidth,
            ];
        }

        return ['font_size' => $fontSize, 'lines' => $result];
    }
}
