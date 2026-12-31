<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\MoonShine\Resources\Pages;

use Closure;
use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use MoonShine\Contracts\UI\ComponentContract;
use MoonShine\Contracts\UI\FieldContract;
use MoonShine\Laravel\Fields\Relationships\BelongsToMany;
use MoonShine\Laravel\Fields\Relationships\RelationRepeater;
use MoonShine\Laravel\Pages\Crud\FormPage;
use MoonShine\UI\Components\Layout\Box;
use MoonShine\UI\Fields\ID;
use MoonShine\UI\Fields\Number;
use MoonShine\UI\Fields\Select;
use MoonShine\UI\Fields\Switcher;
use MoonShine\UI\Fields\Text;
use MoonShine\UI\Fields\Textarea;
use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignTemplate;
use SchilinskiAlexander\MoonShineProductDesigner\MoonShine\Resources\DesignTemplateResource;
use SchilinskiAlexander\MoonShineProductDesigner\MoonShine\Resources\TemplateSizeResource;
use SchilinskiAlexander\MoonShineShop\Channels\Channel;
use SchilinskiAlexander\MoonShineShop\Channels\ChannelRegistry;
use SchilinskiAlexander\MoonShineShop\Models\Product;
use SchilinskiAlexander\MoonShineShop\MoonShine\Resources\Product\ProductResource;
use SchilinskiAlexander\MoonShineTranslatable\Fields\Translatable;
use SchilinskiAlexander\MoonShineTranslatable\Support\Locales;

/**
 * @extends FormPage<DesignTemplateResource, DesignTemplate>
 */
class DesignTemplateFormPage extends FormPage
{
    /**
     * @return list<ComponentContract|FieldContract>
     */
    protected function fields(): iterable
    {
        $t = static fn (string $key): string => (string) __('moonshine-product-designer::admin.'.$key);
        $features = [];

        foreach (DesignTemplate::FEATURES as $feature) {
            $features[] = Switcher::make($t('features.'.$feature), 'feature_'.$feature)
                ->changeFill(static fn (DesignTemplate $template): bool => $template->hasFeature($feature))
                ->onApply(static function (DesignTemplate $template, mixed $value) use ($feature): DesignTemplate {
                    $template->features = [...($template->features ?? []), $feature => (bool) $value];

                    return $template;
                });
        }

        return [
            Box::make([
                ID::make(),
                Text::make($t('name'), 'name')->required()->hint($t('name_hint')),
                Switcher::make($t('is_active'), 'is_active')->default(true),
                Select::make($t('channels'), 'channels')
                    ->options(array_map(static fn (Channel $channel): string => $channel->label, app(ChannelRegistry::class)->all()))
                    ->multiple()
                    ->nullable()
                    ->hint($t('channels_hint')),
                BelongsToMany::make(
                    $t('products'),
                    'products',
                    formatted: static fn (Product $product): string => (string) $product->name,
                    resource: ProductResource::class,
                )->selectMode()->asyncSearch()->hint($t('products_hint')),
                Number::make($t('sort'), 'sort')->default(0),
            ]),

            Box::make($t('features_title'), $features),

            Box::make($t('design_title'), [
                Textarea::make($t('palette'), 'palette')
                    ->hint($t('palette_hint'))
                    ->changeFill(static fn (DesignTemplate $template): string => \is_array($template->palette) ? implode("\n", $template->palette) : (string) $template->palette)
                    ->onApply(static function (DesignTemplate $template, mixed $value): DesignTemplate {
                        $colors = array_values(array_unique(array_map('mb_strtolower', self::lines($value))));
                        $template->palette = $colors !== [] ? $colors : null;

                        return $template;
                    }),
                Switcher::make($t('free_color'), 'free_color'),
                Select::make($t('fonts'), 'fonts')
                    ->options((array) config('moonshine-product-designer.fonts', []))
                    ->multiple()
                    ->nullable(),
                Number::make($t('max_logos'), 'max_logos')->min(0)->max(20)->default(3),
                Number::make($t('max_upload_mb'), 'max_upload_mb')->min(1)->max(50)
                    ->default((int) config('moonshine-product-designer.max_upload_mb', 10)),
            ]),

            RelationRepeater::make($t('sizes'), 'sizes', resource: TemplateSizeResource::class)
                ->fields([
                    ID::make(),
                    Translatable::make($t('size_label'), 'label')->required(),
                    Number::make($t('width_mm'), 'width_mm')->min(1)->step(0.1),
                    Number::make($t('height_mm'), 'height_mm')->min(1)->step(0.1),
                    Number::make($t('bleed_mm'), 'bleed_mm')->min(0)->step(0.1)->default(0),
                    Number::make($t('margin_mm'), 'margin_mm')->min(0)->step(0.1)->default(0),
                    Number::make($t('corner_radius_mm'), 'corner_radius_mm')->min(0)->step(0.1)->default(0),
                    Number::make($t('sort'), 'sort')->default(0),
                ])
                ->creatable()
                ->removable(),
        ];
    }

    protected function rules(DataWrapperContract $item): array
    {
        $t = static fn (string $key, array $replace = []): string => (string) __('moonshine-product-designer::admin.errors.'.$key, $replace);
        $templateId = $item->getKey();

        return [
            'name' => ['required', 'string', 'max:255'],
            'channels' => ['nullable', 'array'],
            'channels.*' => ['string', 'in:'.implode(',', array_keys(app(ChannelRegistry::class)->all()))],
            'fonts' => ['nullable', 'array'],
            'fonts.*' => ['string', 'in:'.implode(',', array_keys((array) config('moonshine-product-designer.fonts', [])))],
            'max_logos' => ['nullable', 'integer', 'min:0', 'max:20'],
            'max_upload_mb' => ['nullable', 'integer', 'min:1', 'max:50'],
            'palette' => ['nullable', 'string', static function (string $attribute, mixed $value, Closure $fail) use ($t): void {
                foreach (self::lines($value) as $line) {
                    if (preg_match('/^#[0-9a-f]{6}$/i', $line) !== 1) {
                        $fail($t('palette', ['value' => $line]));
                    }
                }
            }],
            'products' => ['nullable', 'array', static function (string $attribute, mixed $value, Closure $fail) use ($t, $templateId): void {
                $taken = DesignTemplate::query()
                    ->when($templateId !== null, static fn ($query) => $query->whereKeyNot($templateId))
                    ->whereHas('products', static fn ($query) => $query->whereKey(array_map('intval', (array) $value)))
                    ->with('products')
                    ->get();

                foreach ($taken as $other) {
                    $names = $other->products->whereIn('id', array_map('intval', (array) $value))->map(static fn (Product $product): string => (string) $product->name)->implode(', ');
                    $fail($t('product_taken', ['products' => $names, 'template' => $other->name]));
                }
            }],
            'sizes' => ['required', 'array', 'min:1'],
            ...collect(Locales::rules('label', ['required', 'string', 'max:100']))
                ->mapWithKeys(static fn (array $rules, string $key): array => ["sizes.*.{$key}" => $rules])
                ->all(),
            'sizes.*.width_mm' => ['required', 'numeric', 'min:1', 'max:5000'],
            'sizes.*.height_mm' => ['required', 'numeric', 'min:1', 'max:5000'],
            'sizes.*.bleed_mm' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'sizes.*.margin_mm' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'sizes.*.corner_radius_mm' => ['nullable', 'numeric', 'min:0', 'max:500'],
        ];
    }

    /**
     * @return list<string>
     */
    private static function lines(mixed $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', \is_string($value) ? $value : '') ?: [])));
    }
}
