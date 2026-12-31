<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Support;

use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\Storage;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Design;
use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignAsset;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Symbol;
use SchilinskiAlexander\MoonShineProductDesigner\Models\TemplateSize;

/**
 * Erzeugt eine Seite der Gestaltung als SVG in mm.
 * Druck: mit Beschnitt, Schrift als Pfade, Logos als data-URI eingebettet.
 * Vorschau: Endformat mit Eckenradius und feiner Kontur.
 */
final class DesignRenderer
{
    private const string DEFAULT_BACKGROUND = '#ffffff';

    private const string DEFAULT_COLOR = '#000000';

    public function __construct(private readonly FontMetrics $fonts) {}

    /**
     * Seiten mit Inhalt: Vorderseite immer, Rückseite nur, wenn vorhanden.
     *
     * @return list<string>
     */
    public static function sides(Design $design): array
    {
        return isset($design->document['sides']['back']) ? ['front', 'back'] : ['front'];
    }

    public function render(Design $design, string $side, bool $print = false): string
    {
        $size = $design->size ?? $design->template->sizes()->first();
        $page = $design->document['sides'][$side] ?? ['elements' => []];

        if (! $size instanceof TemplateSize) {
            return '<svg xmlns="http://www.w3.org/2000/svg"/>';
        }

        $n = FontMetrics::number(...);
        $bleed = $print ? $size->bleed_mm : 0.0;
        [$width, $height] = [$size->width_mm, $size->height_mm];
        [$boxWidth, $boxHeight] = [$width + 2 * $bleed, $height + 2 * $bleed];
        $clip = 'clip-'.substr(md5($design->uuid.$side.($print ? 'p' : 'v')), 0, 8);
        $radius = $print ? 0.0 : $size->corner_radius_mm;
        $background = \is_string($page['background'] ?? null) ? $page['background'] : self::DEFAULT_BACKGROUND;

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" version="1.1"'
            .' width="'.$n($boxWidth).'mm" height="'.$n($boxHeight).'mm"'
            .' viewBox="'.$n(-$bleed).' '.$n(-$bleed).' '.$n($boxWidth).' '.$n($boxHeight).'">'
            .'<defs><clipPath id="'.$clip.'"><rect x="'.$n(-$bleed).'" y="'.$n(-$bleed).'" width="'.$n($boxWidth).'" height="'.$n($boxHeight).'" rx="'.$n($radius).'"/></clipPath></defs>'
            .'<g clip-path="url(#'.$clip.')">'
            .'<rect x="'.$n(-$bleed).'" y="'.$n(-$bleed).'" width="'.$n($boxWidth).'" height="'.$n($boxHeight).'" fill="'.$this->color($background, self::DEFAULT_BACKGROUND).'"/>';

        foreach ($page['elements'] ?? [] as $element) {
            $svg .= $this->element($element);
        }

        $svg .= '</g>';

        if (! $print) {
            $svg .= '<rect x="0.1" y="0.1" width="'.$n($width - 0.2).'" height="'.$n($height - 0.2).'" rx="'.$n($radius).'" fill="none" stroke="#9ca3af" stroke-width="0.2"/>';
        }

        return $svg.'</svg>';
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function element(array $element): string
    {
        $n = FontMetrics::number(...);
        [$x, $y, $width, $height] = [(float) ($element['x'] ?? 0), (float) ($element['y'] ?? 0), (float) ($element['width'] ?? 0), (float) ($element['height'] ?? 0)];
        $content = match ($element['type'] ?? null) {
            'text' => $this->text($element),
            'logo' => $this->logo($element, $x, $y, $width, $height),
            'symbol' => $this->symbol($element, $x, $y, $width, $height),
            default => '',
        };

        if ($content === '') {
            return '';
        }

        $rotation = (float) ($element['rotation'] ?? 0);

        return $rotation === 0.0
            ? $content
            : '<g transform="rotate('.$n($rotation).' '.$n($x + $width / 2).' '.$n($y + $height / 2).')">'.$content.'</g>';
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function text(array $element): string
    {
        $n = FontMetrics::number(...);
        $font = (string) ($element['font'] ?? '');
        $variant = $this->fonts->resolve($font, (bool) ($element['bold'] ?? false), (bool) ($element['italic'] ?? false));
        $metrics = $this->fonts->metrics($font, $variant);
        $layout = TextLayout::layout($element, $metrics);
        $scale = $layout['font_size'] / max(1, $metrics['upm']);
        $glyphs = '';

        foreach ($layout['lines'] as $line) {
            $cursor = $line['x'];

            foreach (mb_str_split($line['text']) as $char) {
                $glyph = $this->fonts->glyph($font, $variant, mb_ord($char));

                if ($glyph['svg'] !== '') {
                    $glyphs .= '<g transform="translate('.$n($cursor).' '.$n($line['baseline']).') scale('.self::n6($scale).' '.self::n6(-$scale).')">'.$glyph['svg'].'</g>';
                }

                $cursor += $glyph['advance'] * $scale;
            }
        }

        return $glyphs === '' ? '' : '<g fill="'.$this->color($element['color'] ?? null, self::DEFAULT_COLOR).'">'.$glyphs.'</g>';
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function logo(array $element, float $x, float $y, float $width, float $height): string
    {
        $asset = \is_string($element['asset'] ?? null) ? DesignAsset::query()->where('uuid', $element['asset'])->first() : null;
        $contents = $asset !== null ? Storage::disk($asset->disk)->get($asset->path) : null;

        if ($asset === null || $contents === null) {
            return '';
        }

        $n = FontMetrics::number(...);

        return '<image x="'.$n($x).'" y="'.$n($y).'" width="'.$n($width).'" height="'.$n($height).'" preserveAspectRatio="xMidYMid meet"'
            .' href="data:'.$asset->mime.';base64,'.base64_encode($contents).'"/>';
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function symbol(array $element, float $x, float $y, float $width, float $height): string
    {
        $symbol = is_numeric($element['symbol'] ?? null) ? Symbol::query()->find((int) $element['symbol']) : null;

        if ($symbol === null) {
            return '';
        }

        $document = new DOMDocument;

        if (! @$document->loadXML($symbol->svg, LIBXML_NONET) || ! $document->documentElement instanceof DOMElement) {
            return '';
        }

        $root = $document->documentElement;
        $viewBox = $root->getAttribute('viewBox');

        if ($viewBox === '') {
            $viewBox = '0 0 '.((float) $root->getAttribute('width') ?: 24).' '.((float) $root->getAttribute('height') ?: 24);
        }

        $inner = '';

        foreach ($root->childNodes as $child) {
            $inner .= $document->saveXML($child);
        }

        $n = FontMetrics::number(...);

        return '<svg x="'.$n($x).'" y="'.$n($y).'" width="'.$n($width).'" height="'.$n($height).'" viewBox="'.e($viewBox).'"'
            .' preserveAspectRatio="xMidYMid meet" overflow="visible" fill="'.$this->color($element['color'] ?? null, self::DEFAULT_COLOR).'">'.$inner.'</svg>';
    }

    private function color(mixed $color, string $default): string
    {
        return \is_string($color) && preg_match('/^#[0-9a-f]{6}$/i', $color) === 1 ? mb_strtolower($color) : $default;
    }

    private static function n6(float $value): string
    {
        return rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
    }
}
