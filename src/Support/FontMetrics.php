<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Support;

use FontLib\Font;
use FontLib\Glyph\Outline;
use FontLib\TrueType\File;
use Illuminate\Support\Facades\Cache;

/**
 * Kennzahlen und Glyphenpfade der mitgelieferten TrueType-Schriften.
 * Editor und Renderer setzen Text mit denselben Laufweiten (ohne Unterschneidung).
 */
final class FontMetrics
{
    public const array VARIANTS = ['400-normal', '400-italic', '700-normal', '700-italic'];

    /** @var array<string, File> */
    private array $fonts = [];

    /** @var array<string, array<int, array{advance: int, svg: string}>> */
    private array $glyphs = [];

    public function directory(): string
    {
        $path = config('moonshine-product-designer.font_path');

        return \is_string($path) && $path !== '' ? rtrim($path, '/\\') : \dirname(__DIR__, 2).'/resources/fonts';
    }

    /**
     * Pfad der Schriftdatei, nur für konfigurierte Schriften und bekannte Schnitte.
     */
    public function file(string $key, string $variant): ?string
    {
        if (! \array_key_exists($key, (array) config('moonshine-product-designer.fonts', [])) || ! \in_array($variant, self::VARIANTS, true)) {
            return null;
        }

        $file = $this->directory().'/'.$key.'/'.$key.'-'.$variant.'.ttf';

        return is_file($file) ? $file : null;
    }

    /**
     * @return list<string>
     */
    public function variants(string $key): array
    {
        return array_values(array_filter(self::VARIANTS, fn (string $variant): bool => $this->file($key, $variant) !== null));
    }

    /**
     * Vorhandener Schnitt; fehlt kursiv oder fett, der nächstliegende.
     */
    public function resolve(string $key, bool $bold, bool $italic): string
    {
        $available = $this->variants($key);

        foreach ([[$bold, $italic], [$bold, false], [false, $italic], [false, false]] as [$b, $i]) {
            $variant = ($b ? '700' : '400').'-'.($i ? 'italic' : 'normal');

            if (\in_array($variant, $available, true)) {
                return $variant;
            }
        }

        return $available[0] ?? '400-normal';
    }

    /**
     * @return array{upm: int, ascender: int, descender: int, fallback: int, advances: array<int, int>}
     */
    public function metrics(string $key, string $variant): array
    {
        $file = $this->file($key, $variant);

        if ($file === null) {
            return ['upm' => 1000, 'ascender' => 800, 'descender' => -200, 'fallback' => 500, 'advances' => []];
        }

        /** @var array{upm: int, ascender: int, descender: int, fallback: int, advances: array<int, int>} */
        return Cache::rememberForever('moonshine-product-designer.metrics.'.md5($file.'|'.filemtime($file)), function () use ($file): array {
            $font = $this->font($file);
            $map = $this->characterMap($font);
            /** @var array<int, array{0: int, 1: int}> $hmtx */
            $hmtx = $font->getData('hmtx');
            $advances = [];

            foreach ($map as $codepoint => $index) {
                $advances[$codepoint] = (int) ($hmtx[$index][0] ?? 0);
            }

            $upm = (int) $font->getData('head', 'unitsPerEm');

            return [
                'upm' => $upm,
                'ascender' => (int) $font->getData('hhea', 'ascent'),
                'descender' => (int) $font->getData('hhea', 'descent'),
                'fallback' => $advances[32] ?? intdiv($upm, 2),
                'advances' => $advances,
            ];
        });
    }

    /**
     * Glyphe als SVG-Fragment in Schrifteinheiten (y nach oben).
     *
     * @return array{advance: int, svg: string}
     */
    public function glyph(string $key, string $variant, int $codepoint): array
    {
        $file = $this->file($key, $variant);
        $metrics = $this->metrics($key, $variant);

        if ($file === null) {
            return ['advance' => $metrics['fallback'], 'svg' => ''];
        }

        if (! isset($this->glyphs[$file][$codepoint])) {
            $font = $this->font($file);
            $index = $this->characterMap($font)[$codepoint] ?? null;
            /** @var array<int, Outline> $glyf */
            $glyf = $font->getData('glyf');
            $outline = $index !== null ? ($glyf[$index] ?? null) : null;
            $svg = '';

            if ($outline !== null) {
                $outline->parseData();
                $svg = $this->fragment($outline->getSVGContours());
            }

            $this->glyphs[$file][$codepoint] = [
                'advance' => $index !== null ? ($metrics['advances'][$codepoint] ?? $metrics['fallback']) : $metrics['fallback'],
                'svg' => $svg,
            ];
        }

        return $this->glyphs[$file][$codepoint];
    }

    private function font(string $file): File
    {
        if (! isset($this->fonts[$file])) {
            $font = Font::load($file);

            if (! $font instanceof File) {
                throw new \RuntimeException('Schrift nicht lesbar: '.basename($file));
            }

            $font->parse();
            $this->fonts[$file] = $font;
        }

        return $this->fonts[$file];
    }

    /**
     * Unicode-Zuordnung Zeichen → Glyphe (Plattform 3/1 bevorzugt).
     *
     * @return array<int, int>
     */
    private function characterMap(File $font): array
    {
        /** @var array{subtables: list<array{platformID: int, platformSpecificID: int, glyphIndexArray?: array<int, int>}>} $cmap */
        $cmap = $font->getData('cmap');
        $tables = $cmap['subtables'];
        usort($tables, static fn (array $a, array $b): int => (int) ($b['platformID'] === 3) <=> (int) ($a['platformID'] === 3));

        return $tables[0]['glyphIndexArray'] ?? [];
    }

    /**
     * Konturen einfacher Glyphen als Pfad, zusammengesetzte als Gruppen mit Matrix.
     */
    private function fragment(mixed $contours): string
    {
        if (\is_string($contours)) {
            return trim($contours) === '' ? '' : '<path d="'.trim($contours).'"/>';
        }

        if (! \is_array($contours)) {
            return '';
        }

        $svg = '';

        foreach ($contours as $component) {
            if (! \is_array($component) || ! isset($component['transform'])) {
                continue;
            }

            // Skalierungen liegen als F2Dot14 vor, wenn sie gesetzt sind.
            $matrix = array_map(static fn (mixed $value, int $i): float => \is_int($value) && $i < 4 ? $value / 16384 : (float) $value, $component['transform'], array_keys($component['transform']));
            $svg .= '<g transform="matrix('.implode(' ', array_map(static fn (float $v): string => self::number($v), $matrix)).')">'.$this->fragment($component['contours'] ?? '').'</g>';
        }

        return $svg;
    }

    public static function number(float $value): string
    {
        $text = rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }
}
