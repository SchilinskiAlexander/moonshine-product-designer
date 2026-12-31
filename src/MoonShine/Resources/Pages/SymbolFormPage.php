<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\MoonShine\Resources\Pages;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ClosureValidationRule;
use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use MoonShine\Contracts\UI\ComponentContract;
use MoonShine\Contracts\UI\FieldContract;
use MoonShine\Laravel\Pages\Crud\FormPage;
use MoonShine\UI\Components\Layout\Box;
use MoonShine\UI\Fields\File;
use MoonShine\UI\Fields\ID;
use MoonShine\UI\Fields\Number;
use MoonShine\UI\Fields\Switcher;
use MoonShine\UI\Fields\Text;
use MoonShine\UI\Fields\Textarea;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Symbol;
use SchilinskiAlexander\MoonShineProductDesigner\MoonShine\Resources\SymbolResource;
use SchilinskiAlexander\MoonShineProductDesigner\Support\SvgSanitizer;

/**
 * @extends FormPage<SymbolResource, Symbol>
 */
class SymbolFormPage extends FormPage
{
    /**
     * @return list<ComponentContract|FieldContract>
     */
    protected function fields(): iterable
    {
        $t = static fn (string $key): string => (string) __('moonshine-product-designer::admin.'.$key);

        return [
            Box::make([
                ID::make(),
                Text::make($t('name'), 'name')->required(),
                Text::make($t('category'), 'category'),
                File::make($t('svg_file'), 'svg_file')
                    ->allowedExtensions(['svg'])
                    ->hint($t('svg_file_hint'))
                    ->onApply(static function (Symbol $symbol, mixed $value): Symbol {
                        if ($value instanceof UploadedFile) {
                            $symbol->svg = (string) app(SvgSanitizer::class)->sanitize((string) file_get_contents($value->getRealPath()));
                        }

                        return $symbol;
                    }),
                Textarea::make($t('svg'), 'svg')
                    ->hint($t('svg_hint'))
                    ->onApply(static function (Symbol $symbol, mixed $value): Symbol {
                        // Datei hat Vorrang; sonst den eingegebenen Code bereinigen.
                        if (! request()->hasFile('svg_file') && \is_string($value) && trim($value) !== '') {
                            $symbol->svg = (string) app(SvgSanitizer::class)->sanitize($value);
                        }

                        return $symbol;
                    }),
                Switcher::make($t('is_active'), 'is_active')->default(true),
                Number::make($t('sort'), 'sort')->default(0),
            ]),
        ];
    }

    protected function rules(DataWrapperContract $item): array
    {
        $invalid = (string) __('moonshine-product-designer::admin.errors.svg');
        $check = static function (string $attribute, mixed $value, Closure $fail) use ($invalid): void {
            $svg = $value instanceof UploadedFile ? (string) file_get_contents($value->getRealPath()) : (string) $value;

            if (app(SvgSanitizer::class)->sanitize($svg) === null) {
                $fail($invalid);
            }
        };

        return [
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:100'],
            'svg_file' => ['nullable', 'file', 'max:1024', new ClosureValidationRule($check)],
            'svg' => [request()->hasFile('svg_file') ? 'nullable' : 'required', 'string', 'max:500000', new ClosureValidationRule($check)],
        ];
    }
}
