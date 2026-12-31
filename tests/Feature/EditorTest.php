<?php

declare(strict_types=1);

use SchilinskiAlexander\MoonShineProductDesigner\Models\Design;
use SchilinskiAlexander\MoonShineShop\Models\Cart;

beforeEach(function (): void {
    $this->band = bandProduct();
    $this->template = bandTemplate($this->band);
    $this->size = $this->template->sizes->first();
});

function createDesign(): array
{
    return test()->postJson('/designer/gestaltungen', ['product_id' => test()->band->id, 'size_id' => test()->size->id, 'document' => frontDocument([textElement()])])
        ->assertCreated()
        ->json();
}

// @hlv editor_csp
it('bindet Editor-Skript und -Stil mit Nonce ein und liefert sie aus', function (): void {
    $page = $this->get('/produkt/stoffarmband')->assertOk();

    $page->assertSee('type="module" src="http://localhost/designer/editor/designer.js?v=', false)
        ->assertSee('/designer/editor/designer.css?v=', false)
        ->assertSee('"labels":{', false)
        ->assertSee('"variants":{"400-normal":{"url":"http:\/\/localhost\/designer\/schriften\/lato\/400-normal.ttf"', false);

    $this->get('/designer/editor/designer.js')->assertOk()->assertHeader('Content-Type', 'text/javascript; charset=utf-8');
    $this->get('/designer/editor/designer.css')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get('/designer/editor/fremd.js')->assertNotFound();
    $this->get('/designer/schriften/lato/700-italic.ttf')->assertOk()->assertHeader('Content-Type', 'font/ttf');
    $this->get('/designer/schriften/oswald/400-italic.ttf')->assertNotFound();
    $this->get('/designer/schriften/geheim/400-normal.ttf')->assertNotFound();
});

// @hlv editor_preview
// @hlv PREVIEW_FORBIDDEN
it('zeigt die Vorschau nur dem Eigentümer', function (): void {
    $design = createDesign();

    $this->get('/designer/gestaltungen/'.$design['id'].'/vorschau/front.svg')
        ->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox");
    $this->get('/designer/gestaltungen/'.$design['id'].'/vorschau/back.svg')->assertNotFound();

    $this->flushSession();
    $this->get('/designer/gestaltungen/'.$design['id'].'/vorschau/front.svg')->assertNotFound();
});

// @hlv editor_autosave_cart
it('zeigt die Vorschau im Warenkorb und öffnet die Gestaltung wieder zum Bearbeiten', function (): void {
    $design = createDesign();
    $this->post('/warenkorb', ['product_id' => $this->band->id, 'quantity' => 10, 'design' => $design['id']])->assertSessionHasNoErrors();

    $token = Cart::query()->firstOrFail()->token;

    $this->withCookie('shop_cart', $token)->get('/warenkorb')
        ->assertOk()
        ->assertSee('/designer/gestaltungen/'.$design['id'].'/vorschau/front.svg', false)
        ->assertSee('/produkt/stoffarmband?gestaltung='.$design['id'], false);

    $page = $this->get('/produkt/stoffarmband?gestaltung='.$design['id'])->assertOk();
    $page->assertSee('value="'.$design['id'].'" data-product-designer-design', false)
        ->assertSee('"from_cart":true', false);

    expect(Cart::query()->first()?->items()->count())->toBe(1);
});

it('öffnet fremde oder bestellte Gestaltungen nicht zum Überschreiben', function (): void {
    $design = createDesign();
    Design::query()->where('uuid', $design['id'])->update(['locked_at' => now()]);

    // Bestellt: Inhalt wird übernommen, aber nicht als Gestaltung im Formular gesetzt.
    $this->get('/produkt/stoffarmband?gestaltung='.$design['id'])
        ->assertOk()
        ->assertSee('value="" data-product-designer-design', false)
        ->assertSee('"locked":true', false);

    $this->flushSession();
    $this->get('/produkt/stoffarmband?gestaltung='.$design['id'])->assertOk()->assertSee('"design":null', false);
    $this->get('/produkt/stoffarmband?gestaltung=kein-uuid')->assertOk()->assertSee('"design":null', false);
});
