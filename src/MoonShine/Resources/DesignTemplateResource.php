<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\MoonShine\Resources;

use Illuminate\Contracts\Database\Eloquent\Builder;
use MoonShine\Laravel\Pages\Crud\IndexPage;
use MoonShine\Laravel\Resources\ModelResource;
use MoonShine\MenuManager\Attributes\Group;
use MoonShine\MenuManager\Attributes\Order;
use MoonShine\Support\Attributes\Icon;
use MoonShine\Support\Enums\Action;
use MoonShine\Support\ListOf;
use MoonShine\UI\Fields\ID;
use MoonShine\UI\Fields\Number;
use MoonShine\UI\Fields\Switcher;
use MoonShine\UI\Fields\Text;
use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignTemplate;
use SchilinskiAlexander\MoonShineProductDesigner\MoonShine\Resources\Pages\DesignTemplateFormPage;

/**
 * Designer-Vorlagen (Menü: Katalog → Designer).
 *
 * @extends ModelResource<DesignTemplate>
 */
#[Icon('paint-brush')]
#[Group('moonshine-shop::admin.menu.catalog', 'shopping-bag', translatable: true)]
#[Order(26)]
class DesignTemplateResource extends ModelResource
{
    protected string $model = DesignTemplate::class;

    protected string $column = 'name';

    protected string $sortColumn = 'sort';

    public function getTitle(): string
    {
        return (string) __('moonshine-product-designer::admin.title');
    }

    protected function activeActions(): ListOf
    {
        return parent::activeActions()->except(Action::VIEW);
    }

    protected function pages(): array
    {
        return [
            IndexPage::class,
            DesignTemplateFormPage::class,
        ];
    }

    protected function modifyQueryBuilder(Builder $builder): Builder
    {
        return $builder->withCount(['sizes', 'products']);
    }

    protected function indexFields(): iterable
    {
        $t = static fn (string $key): string => (string) __('moonshine-product-designer::admin.'.$key);

        return [
            ID::make()->sortable(),
            Text::make($t('name'), 'name'),
            Number::make($t('sizes'), 'sizes_count'),
            Number::make($t('products'), 'products_count'),
            Text::make($t('channels'), 'channels', static fn (DesignTemplate $template): string => implode(', ', $template->channels ?? [])),
            Switcher::make($t('is_active'), 'is_active')->updateOnPreview(),
        ];
    }

    protected function search(): array
    {
        return ['id', 'name'];
    }
}
