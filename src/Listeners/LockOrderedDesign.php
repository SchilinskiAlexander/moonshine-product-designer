<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Listeners;

use SchilinskiAlexander\MoonShineProductDesigner\Models\Design;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignerConfigurator;
use SchilinskiAlexander\MoonShineShop\Events\CartItemConvertedToOrderItem;

/**
 * Bestellte Gestaltung schreibschützen und mit der Bestellposition verknüpfen.
 */
final class LockOrderedDesign
{
    public function handle(CartItemConvertedToOrderItem $event): void
    {
        $id = $event->cartItem->meta[DesignerConfigurator::META_DESIGN] ?? null;

        if (! is_numeric($id)) {
            return;
        }

        Design::query()->whereKey((int) $id)->whereNull('locked_at')->update([
            'locked_at' => now(),
            'order_item_id' => $event->orderItem->id,
        ]);
    }
}
