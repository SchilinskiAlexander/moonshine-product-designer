<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Support;

use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignTemplate;
use SchilinskiAlexander\MoonShineShop\Channels\ChannelContext;
use SchilinskiAlexander\MoonShineShop\Contracts\ChannelCatalog;
use SchilinskiAlexander\MoonShineShop\Models\Product;

/**
 * Produkt mit Vorlage im aktuellen Shop, sonst 404 (TEMPLATE_NOT_AVAILABLE).
 */
final class Designable
{
    /**
     * @return array{Product, DesignTemplate}
     */
    public static function resolve(int $productId): array
    {
        $channel = app(ChannelContext::class)->current();
        $product = Product::query()->published()->find($productId);
        $template = $product !== null && app(ChannelCatalog::class)->isAvailable($product, $channel)
            ? DesignTemplate::forProduct($product, $channel)
            : null;

        abort_if($product === null || $template === null, 404);

        return [$product, $template];
    }
}
