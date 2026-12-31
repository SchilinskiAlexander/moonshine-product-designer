{{--
    Bestellbereich eines Designer-Produkts. Der Editor (Stufe 5) hängt sich an
    [data-product-designer], lädt die Konfiguration und setzt nach dem Speichern
    die Gestaltung in das versteckte Feld „design“.
--}}
<form method="post" action="{{ shop_route('cart.add') }}" class="product-designer space-y-4" data-product-designer-form>
    @csrf
    <input type="hidden" name="product_id" value="{{ $product->id }}">
    <input type="hidden" name="design" value="{{ old('design', $config['design']['locked'] ?? true ? '' : ($config['design']['id'] ?? '')) }}" data-product-designer-design>

    <div
        class="product-designer__editor"
        data-product-designer
        data-config-url="{{ shop_route('designer.template', ['product' => $product->id]) }}"
        data-design-url="{{ shop_route('designer.designs.store') }}"
    >
        <p class="text-sm text-gray-600">{{ __('moonshine-product-designer::designer.loading') }}</p>
        <noscript><p class="text-sm text-red-700">{{ __('moonshine-product-designer::designer.noscript') }}</p></noscript>
    </div>
    <script type="application/json" data-product-designer-config>@json($config)</script>
    <link rel="stylesheet" href="{{ \SchilinskiAlexander\MoonShineProductDesigner\Http\Controllers\EditorFilesController::url('designer.css') }}" nonce="{{ shop_csp_nonce() }}">
    <script type="module" src="{{ \SchilinskiAlexander\MoonShineProductDesigner\Http\Controllers\EditorFilesController::url('designer.js') }}" nonce="{{ shop_csp_nonce() }}"></script>

    @error('design')
        <div class="rounded border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert">
            @foreach ($errors->get('design') as $message)
                <p>{{ $message }}</p>
            @endforeach
        </div>
    @enderror

    @include('moonshine-shop::partials.option-fields', ['fields' => $fields])
    @include('moonshine-shop::partials.system-confirm', ['product' => $product])

    <div class="flex items-end gap-3">
        <div>
            <label for="designer-quantity" class="block text-sm font-medium">{{ __('moonshine-shop::shop.product.quantity') }}</label>
            <input id="designer-quantity" type="number" name="quantity" value="{{ old('quantity', $rules->min) }}" min="{{ $rules->min }}" step="{{ $rules->step }}"@if ($rules->max !== null) max="{{ $rules->max }}"@endif class="mt-1 w-24 rounded border-gray-300">
        </div>
        <button type="submit" class="rounded bg-blue-700 px-5 py-2.5 font-semibold text-white hover:bg-blue-800">
            {{ __('moonshine-shop::shop.product.add_to_cart') }}
        </button>
    </div>
</form>
