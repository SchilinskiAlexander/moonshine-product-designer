<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\MoonShine\Resources;

use MoonShine\Laravel\Resources\ModelResource;
use MoonShine\MenuManager\Attributes\SkipMenu;
use SchilinskiAlexander\MoonShineProductDesigner\Models\TemplateSize;

/**
 * Größen einer Vorlage, nur innerhalb der Vorlage bearbeitet.
 *
 * @extends ModelResource<TemplateSize>
 */
#[SkipMenu]
class TemplateSizeResource extends ModelResource
{
    protected string $model = TemplateSize::class;

    protected string $column = 'label';

    public function getTitle(): string
    {
        return (string) __('moonshine-product-designer::admin.sizes');
    }
}
