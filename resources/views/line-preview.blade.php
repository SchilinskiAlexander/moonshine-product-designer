@use('SchilinskiAlexander\MoonShineProductDesigner\Models\Design')
@use('SchilinskiAlexander\MoonShineProductDesigner\Support\DesignOwner')
@use('SchilinskiAlexander\MoonShineProductDesigner\Support\DesignRenderer')
{{-- Vorschau der Gestaltung an Positionen in Warenkorb, Kasse und Bestellansicht (moonshine-shop.line_item_partials). --}}
@php($designId = $meta['design_id'] ?? null)
@if (is_numeric($designId))
    @php($design = Design::query()->with('product')->find((int) $designId))
    @if ($design !== null && app(DesignOwner::class)->owns($design))
        <span class="designer-line mt-2 flex flex-wrap items-center gap-2">
            @foreach (DesignRenderer::sides($design) as $side)
                <img
                    src="{{ shop_route('designer.designs.preview', ['design' => $design->uuid, 'side' => $side]) }}"
                    alt="{{ __('moonshine-product-designer::designer.preview_alt', ['side' => __('moonshine-product-designer::designer.sides.'.$side), 'number' => $design->number()]) }}"
                    class="designer-line__preview h-10 w-auto max-w-[14rem] rounded border border-gray-200 bg-white"
                    loading="lazy"
                >
            @endforeach
            @if ($context === 'cart' && ! $design->isLocked() && $design->product !== null)
                <a href="{{ shop_route('product', ['slug' => $design->product->slug]) }}?gestaltung={{ $design->uuid }}" class="designer-line__edit text-sm underline">{{ __('moonshine-product-designer::designer.edit') }}</a>
            @endif
        </span>
    @endif
@endif
