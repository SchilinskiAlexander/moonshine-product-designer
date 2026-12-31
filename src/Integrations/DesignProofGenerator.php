<?php

declare(strict_types=1);

namespace SchilinskiAlexander\MoonShineProductDesigner\Integrations;

use SchilinskiAlexander\MoonShineOrderFiles\Contracts\ProofGenerator;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Design;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignRenderer;
use SchilinskiAlexander\MoonShineShop\Models\Order;

/**
 * Korrekturabzug aus den Gestaltungen einer Bestellung (moonshine-order-files):
 * Vorschau-SVG je Gestaltung und Seite. Nur registriert, wenn moonshine-order-files installiert ist.
 */
final class DesignProofGenerator implements ProofGenerator
{
    public function __construct(private readonly DesignRenderer $renderer) {}

    public function files(Order $order): array
    {
        $designs = Design::query()
            ->whereIn('order_item_id', $order->items()->pluck('id'))
            ->with('size')
            ->orderBy('order_item_id')
            ->get();
        $files = [];

        foreach ($designs as $design) {
            foreach (DesignRenderer::sides($design) as $side) {
                $files[] = [
                    'name' => __('moonshine-product-designer::designer.option_design').' '.$design->number().' '.__('moonshine-product-designer::designer.sides.'.$side).'.svg',
                    'mime' => 'image/svg+xml',
                    'contents' => $this->renderer->render($design, $side),
                ];
            }
        }

        return $files;
    }
}
