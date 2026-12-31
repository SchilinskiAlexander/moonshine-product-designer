<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Support;

use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignTemplate;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Symbol;
use SchilinskiAlexander\MoonShineProductDesigner\Models\TemplateSize;
use SchilinskiAlexander\MoonShineShop\Models\Product;

/**
 * Konfiguration des Editors: nur freigegebene Funktionen der Vorlage.
 */
final class TemplateConfig
{
    /**
     * Schriften mit Schnitten, Datei-URL und Kennzahlen für das Textlayout im Editor.
     *
     * @return list<array<string, mixed>>
     */
    public static function fonts(DesignTemplate $template): array
    {
        $metrics = app(FontMetrics::class);
        $fonts = [];

        foreach ($template->availableFonts() as $key => $name) {
            $variants = [];

            foreach ($metrics->variants($key) as $variant) {
                $variants[$variant] = [
                    'url' => shop_route('designer.font', ['font' => $key, 'variant' => $variant]),
                    ...$metrics->metrics($key, $variant),
                ];
            }

            if ($variants !== []) {
                $fonts[] = ['key' => $key, 'name' => $name, 'variants' => $variants];
            }
        }

        return $fonts;
    }

    /**
     * @return array<string, mixed>
     */
    public static function for(DesignTemplate $template, Product $product): array
    {
        $features = [];

        foreach (DesignTemplate::FEATURES as $feature) {
            $features[$feature] = $template->hasFeature($feature);
        }

        return [
            'product_id' => $product->id,
            'features' => $features,
            'sizes' => $template->sizes->map(static fn (TemplateSize $size): array => [
                'id' => $size->id,
                'label' => $size->label,
                'name' => $size->displayName(),
                'width_mm' => $size->width_mm,
                'height_mm' => $size->height_mm,
                'bleed_mm' => $size->bleed_mm,
                'margin_mm' => $size->margin_mm,
                'corner_radius_mm' => $size->corner_radius_mm,
            ])->values()->all(),
            'palette' => $template->palette ?? [],
            'free_color' => $template->free_color,
            'fonts' => self::fonts($template),
            'max_logos' => $features['logos'] ? $template->max_logos : 0,
            'max_upload_mb' => $template->max_upload_mb,
            'symbols' => $features['symbols']
                ? Symbol::query()->active()->orderBy('sort')->orderBy('name')->get()->map(static fn (Symbol $symbol): array => [
                    'id' => $symbol->id,
                    'name' => $symbol->name,
                    'category' => $symbol->category,
                    'svg' => $symbol->svg,
                ])->values()->all()
                : [],
            'limits' => [
                'max_elements_per_side' => (int) config('moonshine-product-designer.max_elements_per_side', 50),
                'max_text_length' => (int) config('moonshine-product-designer.max_text_length', 200),
            ],
            'urls' => [
                'designs' => shop_route('designer.designs.store'),
                'logos' => shop_route('designer.logos.store'),
            ],
        ];
    }
}
