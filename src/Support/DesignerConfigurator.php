<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SchilinskiAlexander\MoonShineProductDesigner\Http\Controllers\DesignController;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Design;
use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignTemplate;
use SchilinskiAlexander\MoonShineProductDesigner\Models\TemplateSize;
use SchilinskiAlexander\MoonShineShop\Cart\Configuration;
use SchilinskiAlexander\MoonShineShop\Channels\Channel;
use SchilinskiAlexander\MoonShineShop\Contracts\ProductConfigurator;
use SchilinskiAlexander\MoonShineShop\Models\Product;

/**
 * Übernimmt das Bestellformular von Produkten mit freigegebener Vorlage und
 * verlangt eine gespeicherte Gestaltung (`design`) für den Warenkorb.
 */
final readonly class DesignerConfigurator implements ProductConfigurator
{
    public const string META_DESIGN = 'design_id';

    public function __construct(
        private DesignOwner $owner,
        private DesignValidator $validator,
    ) {}

    public function priority(): int
    {
        return 100;
    }

    public function handles(Product $product, Channel $channel): bool
    {
        return DesignTemplate::forProduct($product, $channel) !== null;
    }

    public function render(Product $product, Channel $channel, array $context): string
    {
        $template = DesignTemplate::forProduct($product, $channel);

        $config = $template !== null ? TemplateConfig::for($template, $product) : [];
        $config['labels'] = (array) __('moonshine-product-designer::designer.editor');
        $config['labels']['side_names'] = (array) __('moonshine-product-designer::designer.sides');
        $config['design'] = $this->resume($product);

        return view('moonshine-product-designer::configurator', [
            'product' => $product,
            'template' => $template,
            'config' => $config,
            'fields' => $context['fields'],
            'rules' => $context['rules'],
        ])->render();
    }

    public function configure(Product $product, Channel $channel, Request $request): Configuration
    {
        $template = DesignTemplate::forProduct($product, $channel);
        $uuid = $request->input('design');
        $design = \is_string($uuid) && $template !== null
            ? $this->owner->scope(Design::query())->where('uuid', $uuid)->where('product_id', $product->id)->first()
            : null;

        if ($template === null || $design === null) {
            throw ValidationException::withMessages(['design' => [__('moonshine-product-designer::designer.errors.required')]]);
        }

        $size = $template->sizes->firstWhere('id', $design->size_id);
        $errors = $size instanceof TemplateSize
            ? $this->validator->errors($template, $size, $design->document, $design->assetIds())
            : ['size_id' => [__('moonshine-product-designer::designer.errors.size')]];

        if ($errors !== []) {
            throw ValidationException::withMessages(['design' => [__('moonshine-product-designer::designer.errors.outdated'), ...array_merge(...array_values($errors))]]);
        }

        // Bestellte Gestaltung erneut bestellen: mit einer Kopie arbeiten.
        if ($design->isLocked()) {
            $design = $design->duplicate($this->owner->attributes());
        }

        /** @var TemplateSize $size */
        $t = static fn (string $key): string => (string) __('moonshine-product-designer::designer.'.$key);

        return new Configuration(
            options: [
                $t('option_size') => $size->displayName(),
                $t('option_design') => $design->number(),
            ],
            meta: [self::META_DESIGN => $design->id],
        );
    }

    /**
     * Gestaltung zum Weiterbearbeiten: aus dem Warenkorb (?gestaltung=) oder nach einem Fehler (old('design')).
     *
     * @return array<string, mixed>|null
     */
    private function resume(Product $product): ?array
    {
        $uuid = request()->query('gestaltung', request()->old('design'));

        if (! \is_string($uuid) || ! Str::isUuid($uuid)) {
            return null;
        }

        $design = $this->owner->scope(Design::query())->where('uuid', $uuid)->where('product_id', $product->id)->first();

        return $design !== null ? [...DesignController::payload($design), 'from_cart' => request()->has('gestaltung')] : null;
    }
}
