<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\MoonShine;

use MoonShine\UI\Fields\Preview;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Design;
use SchilinskiAlexander\MoonShineShop\Contracts\OrderAdminExtension;
use SchilinskiAlexander\MoonShineShop\Models\Order;

/**
 * Bereich „Gestaltungen“ in der Bestellansicht: Vorschau, Druckdaten, Originallogos.
 */
final class OrderDesignsExtension implements OrderAdminExtension
{
    public function detailFields(): array
    {
        return [
            Preview::make((string) __('moonshine-product-designer::admin.order.title'), 'id', static function (mixed $order): string {
                if (! $order instanceof Order) {
                    return '';
                }

                $names = $order->items()->pluck('name', 'id')->all();
                $designs = Design::query()->with('size')->whereIn('order_item_id', array_keys($names))->orderBy('id')->get();

                return view('moonshine-product-designer::admin.order-designs', ['designs' => $designs, 'names' => $names])->render();
            }),
        ];
    }
}
