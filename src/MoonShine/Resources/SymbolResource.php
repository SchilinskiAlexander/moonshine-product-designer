<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\MoonShine\Resources;

use MoonShine\Laravel\Pages\Crud\IndexPage;
use MoonShine\Laravel\Resources\ModelResource;
use MoonShine\MenuManager\Attributes\Group;
use MoonShine\MenuManager\Attributes\Order;
use MoonShine\Support\Attributes\Icon;
use MoonShine\Support\Enums\Action;
use MoonShine\Support\ListOf;
use MoonShine\UI\Fields\ID;
use MoonShine\UI\Fields\Preview;
use MoonShine\UI\Fields\Switcher;
use MoonShine\UI\Fields\Text;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Symbol;
use SchilinskiAlexander\MoonShineProductDesigner\MoonShine\Resources\Pages\SymbolFormPage;

/**
 * Symbolbibliothek des Designers (Menü: Katalog). SVG als Datei oder Code, wird bereinigt gespeichert.
 *
 * @extends ModelResource<Symbol>
 */
#[Icon('star')]
#[Group('moonshine-shop::admin.menu.catalog', 'shopping-bag', translatable: true)]
#[Order(27)]
class SymbolResource extends ModelResource
{
    protected string $model = Symbol::class;

    protected string $column = 'name';

    protected string $sortColumn = 'sort';

    public function getTitle(): string
    {
        return (string) __('moonshine-product-designer::admin.symbols');
    }

    protected function activeActions(): ListOf
    {
        return parent::activeActions()->except(Action::VIEW);
    }

    protected function indexFields(): iterable
    {
        $t = static fn (string $key): string => (string) __('moonshine-product-designer::admin.'.$key);

        return [
            ID::make()->sortable(),
            Preview::make($t('symbol_preview'), 'svg', static fn (Symbol $symbol): string => '<img alt="" style="width:2rem;height:2rem" src="data:image/svg+xml;base64,'.base64_encode($symbol->svg).'">'),
            Text::make($t('name'), 'name'),
            Text::make($t('category'), 'category'),
            Switcher::make($t('is_active'), 'is_active')->updateOnPreview(),
        ];
    }

    protected function pages(): array
    {
        return [
            IndexPage::class,
            SymbolFormPage::class,
        ];
    }

    protected function search(): array
    {
        return ['id', 'name', 'category'];
    }
}
