<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Design;
use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignAsset;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignerConfigurator;
use SchilinskiAlexander\MoonShineShop\Events\CartItemConvertedToOrderItem;
use SchilinskiAlexander\MoonShineShop\Models\Cart;
use SchilinskiAlexander\MoonShineShop\Models\CartItem;
use SchilinskiAlexander\MoonShineShop\Models\Order;

beforeEach(function (): void {
    $this->band = bandProduct();
    $this->template = bandTemplate($this->band);
    $this->size = $this->template->sizes->first();
});

function designId(int $productId, int $sizeId): string
{
    return (string) test()->postJson('/designer/gestaltungen', ['product_id' => $productId, 'size_id' => $sizeId, 'document' => frontDocument([textElement()])])
        ->assertCreated()
        ->json('id');
}

function designCartItem(): CartItem
{
    return Cart::query()->latest('id')->firstOrFail()->items()->latest('id')->firstOrFail();
}

/**
 * Bestellposition zur Warenkorbposition, wie beim Abschluss der Kasse.
 */
function convertToOrder(CartItem $item): void
{
    $order = Order::factory()->create();
    $orderItem = $order->items()->create(['product_id' => $item->product_id, 'name' => 'Stoffarmband', 'quantity' => $item->quantity]);

    event(new CartItemConvertedToOrderItem($item, $orderItem));
}

// @hlv DESIGN_REQUIRED
it('verlangt eine gespeicherte Gestaltung des Produkts', function (): void {
    $this->post('/warenkorb', ['product_id' => $this->band->id, 'quantity' => 10])
        ->assertSessionHasErrors(['design' => 'Bitte speichern Sie zuerst Ihre Gestaltung.']);

    $other = bandProduct('tasse');
    $foreign = designId($other->id, bandTemplate($other)->sizes->first()->id);

    $this->post('/warenkorb', ['product_id' => $this->band->id, 'quantity' => 10, 'design' => $foreign])
        ->assertSessionHasErrors('design');

    expect(Cart::query()->first()?->items()->count() ?? 0)->toBe(0);
});

// @hlv design_to_order
// @hlv DESIGN_LOCKED
it('legt die Gestaltung an die Position und sperrt sie mit der Bestellung', function (): void {
    $id = designId($this->band->id, $this->size->id);

    $this->post('/warenkorb', ['product_id' => $this->band->id, 'quantity' => 10, 'design' => $id])->assertSessionHas('success');

    $design = Design::query()->where('uuid', $id)->sole();
    $item = designCartItem();

    expect($item->meta)->toBe([DesignerConfigurator::META_DESIGN => $design->id])
        ->and($item->options)->toBe(['Größe' => 'Erwachsene (202 × 15 mm)', 'Gestaltung' => $design->number()]);

    convertToOrder($item);

    expect($design->refresh()->isLocked())->toBeTrue()
        ->and($design->order_item_id)->not->toBeNull();

    $this->putJson('/designer/gestaltungen/'.$id, ['size_id' => $this->size->id, 'document' => frontDocument()])
        ->assertStatus(409)
        ->assertJsonPath('message', 'Diese Gestaltung wurde bereits bestellt und kann nicht mehr geändert werden.');
});

// @hlv design_reorder_copy
it('bestellt eine gesperrte Gestaltung als Kopie nach', function (): void {
    $id = designId($this->band->id, $this->size->id);
    $this->post('/warenkorb', ['product_id' => $this->band->id, 'quantity' => 10, 'design' => $id]);
    convertToOrder(designCartItem());

    $this->post('/warenkorb', ['product_id' => $this->band->id, 'quantity' => 20, 'design' => $id])->assertSessionHas('success');

    $original = Design::query()->where('uuid', $id)->sole();
    $copy = Design::query()->findOrFail(designCartItem()->meta[DesignerConfigurator::META_DESIGN]);

    expect($copy->id)->not->toBe($original->id)
        ->and($copy->copied_from_id)->toBe($original->id)
        ->and($copy->isLocked())->toBeFalse()
        ->and($copy->document)->toBe($original->document);
});

// @hlv design_validated
it('lehnt eine Gestaltung ab, die nicht mehr zur Vorlage passt', function (): void {
    $id = designId($this->band->id, $this->size->id);
    $this->template->update(['fonts' => ['oswald']]);

    $this->post('/warenkorb', ['product_id' => $this->band->id, 'quantity' => 10, 'design' => $id])
        ->assertSessionHasErrors('design');
});

// @hlv design_prune
it('löscht alte, nicht bestellte Gestaltungen und ungenutzte Uploads', function (): void {
    Storage::fake('local');
    $old = now()->subDays(31);

    $make = function (array $attributes = []) use ($old): Design {
        $design = Design::query()->create([
            'template_id' => $this->template->id, 'product_id' => $this->band->id, 'size_id' => $this->size->id,
            'channel_key' => 'b2c', 'owner_token' => 'gast', 'document' => frontDocument(), ...$attributes,
        ]);
        Design::query()->whereKey($design->id)->update(['updated_at' => $old, 'created_at' => $old]);

        return $design;
    };

    $stale = $make();
    $locked = $make(['locked_at' => now()]);
    $inCart = $make();
    $fresh = Design::query()->create(['template_id' => $this->template->id, 'product_id' => $this->band->id, 'channel_key' => 'b2c', 'owner_token' => 'gast', 'document' => frontDocument()]);
    Cart::query()->create(['token' => 'abc', 'channel' => 'b2c'])->items()->create(['product_id' => $this->band->id, 'quantity' => 1, 'meta' => [DesignerConfigurator::META_DESIGN => $inCart->id]]);

    Storage::disk('local')->put('product-designer/alt.png', 'x');
    $unused = DesignAsset::query()->create(['owner_token' => 'gast', 'disk' => 'local', 'path' => 'product-designer/alt.png', 'original_name' => 'a.png', 'mime' => 'image/png', 'size' => 1, 'rights_confirmed_at' => $old]);
    $used = DesignAsset::query()->create(['owner_token' => 'gast', 'disk' => 'local', 'path' => 'product-designer/b.png', 'original_name' => 'b.png', 'mime' => 'image/png', 'size' => 1, 'rights_confirmed_at' => $old]);
    DesignAsset::query()->whereKey([$unused->id, $used->id])->update(['created_at' => $old]);
    $locked->update(['document' => frontDocument([['type' => 'logo', 'x' => 1, 'y' => 1, 'width' => 5, 'height' => 5, 'asset' => $used->uuid]])]);

    $this->artisan('designer:prune')->assertSuccessful();

    expect(Design::query()->pluck('id')->sort()->values()->all())->toBe(collect([$locked->id, $inCart->id, $fresh->id])->sort()->values()->all())
        ->and(DesignAsset::query()->pluck('id')->all())->toBe([$used->id]);
    Storage::disk('local')->assertMissing('product-designer/alt.png');
});
