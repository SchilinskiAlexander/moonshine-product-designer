{{-- Gestaltungen einer Bestellung im Admin: Vorschau je Seite, Druckdaten und Originallogos. --}}
@if ($designs->isEmpty())
    <p>{{ __('moonshine-product-designer::admin.order.none') }}</p>
@else
    <div style="display:grid;gap:1rem">
        @foreach ($designs as $design)
            <div style="border:1px solid rgba(127,127,127,.3);border-radius:.5rem;padding:.75rem">
                <p style="font-weight:600">{{ $names[$design->order_item_id] ?? '' }} · {{ __('moonshine-product-designer::designer.option_design') }} {{ $design->number() }}@if ($design->size) · {{ $design->size->displayName() }}@endif</p>
                <div style="display:flex;flex-wrap:wrap;gap:.75rem;margin:.5rem 0">
                    @foreach (\SchilinskiAlexander\MoonShineProductDesigner\Support\DesignRenderer::sides($design) as $side)
                        <figure style="margin:0">
                            <img src="{{ route('moonshine-product-designer.preview', ['design' => $design->id, 'side' => $side]) }}" alt="{{ __('moonshine-product-designer::designer.sides.'.$side) }}" style="max-width:28rem;width:100%;height:auto;background:#fff;border-radius:.25rem">
                            <figcaption style="font-size:.85em">
                                {{ __('moonshine-product-designer::designer.sides.'.$side) }} ·
                                <a href="{{ route('moonshine-product-designer.print', ['design' => $design->id, 'side' => $side]) }}">{{ __('moonshine-product-designer::admin.order.print_svg') }}</a>
                            </figcaption>
                        </figure>
                    @endforeach
                </div>
                <a href="{{ route('moonshine-product-designer.zip', ['design' => $design->id]) }}">{{ __('moonshine-product-designer::admin.order.zip') }}</a>
            </div>
        @endforeach
    </div>
@endif
