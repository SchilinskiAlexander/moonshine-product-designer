<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Support;

use Illuminate\Validation\ValidationException;
use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignAsset;
use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignTemplate;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Symbol;
use SchilinskiAlexander\MoonShineProductDesigner\Models\TemplateSize;

/**
 * Prüft ein Gestaltungsdokument gegen die Vorlage: nur freigegebene Funktionen,
 * Farben der Palette, Schriften der Vorlage, eigene Logos, Grenzen und Maße.
 */
final readonly class DesignValidator
{
    private const string DEFAULT_COLOR = '#000000';

    public function __construct(private DesignOwner $owner) {}

    /**
     * @param  list<string>  $trustedAssets  Logos, die ohne Eigentümerprüfung erlaubt sind (bereits in der Gestaltung)
     *
     * @throws ValidationException
     */
    public function validate(DesignTemplate $template, TemplateSize $size, mixed $document, array $trustedAssets = []): void
    {
        $errors = $this->errors($template, $size, $document, $trustedAssets);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  list<string>  $trustedAssets
     * @return array<string, list<string>>
     */
    public function errors(DesignTemplate $template, TemplateSize $size, mixed $document, array $trustedAssets = []): array
    {
        $errors = [];
        $add = static function (string $key, string $message, array $replace = []) use (&$errors): void {
            $errors['document'.($key === '' ? '' : '.'.$key)][] = (string) __('moonshine-product-designer::designer.errors.'.$message, $replace);
        };

        $sides = \is_array($document) ? ($document['sides'] ?? null) : null;

        if (! \is_array($sides) || ! \is_array($sides['front'] ?? null)) {
            $add('', 'structure');

            return $errors;
        }

        $logos = [];

        foreach ($sides as $sideKey => $side) {
            $key = 'sides.'.$sideKey;

            if (! \in_array($sideKey, ['front', 'back'], true) || ! \is_array($side)) {
                $add($key, 'structure');

                continue;
            }

            if ($sideKey === 'back' && ! $template->hasFeature('back')) {
                $add($key, 'feature_back');

                continue;
            }

            $background = $side['background'] ?? null;

            if ($background !== null && (! $template->hasFeature('colors') || ! \is_string($background) || ! $template->allowsColor($background))) {
                $add($key.'.background', $template->hasFeature('colors') ? 'color' : 'feature_colors');
            }

            $elements = $side['elements'] ?? [];

            if (! \is_array($elements) || ! array_is_list($elements)) {
                $add($key.'.elements', 'structure');

                continue;
            }

            $max = (int) config('moonshine-product-designer.max_elements_per_side', 50);

            if (\count($elements) > $max) {
                $add($key.'.elements', 'too_many_elements', ['max' => (string) $max]);

                continue;
            }

            foreach ($elements as $index => $element) {
                $elementKey = $key.'.elements.'.$index;

                if (! \is_array($element)) {
                    $add($elementKey, 'structure');

                    continue;
                }

                if (! $this->geometryValid($element, $size)) {
                    $add($elementKey, 'geometry');
                }

                match ($element['type'] ?? null) {
                    'text' => $this->checkText($template, $element, $elementKey, $add),
                    'logo' => $this->checkLogo($template, $element, $elementKey, $add, $trustedAssets, $logos),
                    'symbol' => $this->checkSymbol($template, $element, $elementKey, $add),
                    default => $add($elementKey, 'structure'),
                };
            }
        }

        if (\count(array_unique($logos)) > $template->max_logos) {
            $add('sides', 'too_many_logos', ['max' => (string) $template->max_logos]);
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function geometryValid(array $element, TemplateSize $size): bool
    {
        foreach (['x', 'y', 'width', 'height'] as $key) {
            if (! is_numeric($element[$key] ?? null)) {
                return false;
            }
        }

        $rotation = $element['rotation'] ?? 0;
        [$x, $y, $width, $height] = [(float) $element['x'], (float) $element['y'], (float) $element['width'], (float) $element['height']];
        [$maxWidth, $maxHeight] = [$size->width_mm + 2 * $size->bleed_mm, $size->height_mm + 2 * $size->bleed_mm];

        return $width > 0 && $height > 0
            && $width <= 2 * $maxWidth && $height <= 2 * $maxHeight
            && $x >= -$maxWidth && $x <= $maxWidth
            && $y >= -$maxHeight && $y <= $maxHeight
            && is_numeric($rotation) && abs((float) $rotation) <= 360;
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function checkText(DesignTemplate $template, array $element, string $key, \Closure $add): void
    {
        if (! $template->hasFeature('text')) {
            $add($key, 'feature_text');

            return;
        }

        $text = $element['text'] ?? null;
        $max = (int) config('moonshine-product-designer.max_text_length', 200);

        if (! \is_string($text) || trim($text) === '' || mb_strlen($text) > $max) {
            $add($key.'.text', 'text', ['max' => (string) $max]);
        }

        if (! \is_string($element['font'] ?? null) || ! \array_key_exists($element['font'], $template->availableFonts())) {
            $add($key.'.font', 'font');
        }

        $this->checkColor($template, $element, $key, $add);

        foreach (['bold', 'italic'] as $flag) {
            if (isset($element[$flag]) && ! \is_bool($element[$flag])) {
                $add($key.'.'.$flag, 'structure');
            }
        }

        if (isset($element['align']) && ! \in_array($element['align'], ['left', 'center', 'right'], true)) {
            $add($key.'.align', 'structure');
        }
    }

    /**
     * @param  array<string, mixed>  $element
     * @param  list<string>  $trustedAssets
     * @param  list<string>  $logos
     */
    private function checkLogo(DesignTemplate $template, array $element, string $key, \Closure $add, array $trustedAssets, array &$logos): void
    {
        if (! $template->hasFeature('logos')) {
            $add($key, 'feature_logos');

            return;
        }

        $uuid = $element['asset'] ?? null;
        $asset = \is_string($uuid) ? DesignAsset::query()->where('uuid', $uuid)->first() : null;

        if ($asset === null || (! \in_array($asset->uuid, $trustedAssets, true) && ! $this->owner->owns($asset))) {
            $add($key.'.asset', 'asset');

            return;
        }

        $logos[] = $asset->uuid;
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function checkSymbol(DesignTemplate $template, array $element, string $key, \Closure $add): void
    {
        if (! $template->hasFeature('symbols')) {
            $add($key, 'feature_symbols');

            return;
        }

        $id = $element['symbol'] ?? null;

        if (! \is_int($id) || ! Symbol::query()->active()->whereKey($id)->exists()) {
            $add($key.'.symbol', 'symbol');
        }

        $this->checkColor($template, $element, $key, $add);
    }

    /**
     * Text- und Symbolfarbe: aus der Palette (oder frei); ohne Palette nur Schwarz.
     *
     * @param  array<string, mixed>  $element
     */
    private function checkColor(DesignTemplate $template, array $element, string $key, \Closure $add): void
    {
        $color = $element['color'] ?? self::DEFAULT_COLOR;

        if (! \is_string($color) || (mb_strtolower($color) !== self::DEFAULT_COLOR && ! $template->allowsColor($color))) {
            $add($key.'.color', 'color');
        }
    }
}
