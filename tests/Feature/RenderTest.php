<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use SchilinskiAlexander\MoonShineOrderFiles\Contracts\ProofGenerator;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Design;
use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignAsset;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Symbol;
use SchilinskiAlexander\MoonShineProductDesigner\Support\DesignRenderer;
use SchilinskiAlexander\MoonShineProductDesigner\Support\FontMetrics;
use SchilinskiAlexander\MoonShineShop\Models\Order;
use SchilinskiAlexander\MoonShineShop\MoonShine\Resources\Order\OrderResource;

beforeEach(function (): void {
    Storage::fake('local');
    $this->band = bandProduct();
    $this->template = bandTemplate($this->band, ['features' => ['text' => true, 'logos' => true, 'colors' => true, 'symbols' => true, 'back' => true]]);
    $this->size = $this->template->sizes->first();
    $this->size->update(['bleed_mm' => 2, 'corner_radius_mm' => 3]);
});

/**
 * @param  array<string, mixed>  $document
 */
function storedDesign(array $document, array $attributes = []): Design
{
    return Design::query()->create([
        'template_id' => test()->template->id,
        'product_id' => test()->band->id,
        'size_id' => test()->size->id,
        'channel_key' => 'b2c',
        'owner_token' => 'fremd',
        'document' => $document,
        ...$attributes,
    ]);
}

it('liefert Kennzahlen und Glyphen der mitgelieferten Schriften', function (): void {
    $fonts = app(FontMetrics::class);

    expect($fonts->variants('lato'))->toBe(FontMetrics::VARIANTS)
        ->and($fonts->variants('oswald'))->toBe(['400-normal', '700-normal'])
        ->and($fonts->resolve('oswald', true, true))->toBe('700-normal')
        ->and($fonts->resolve('pacifico', true, false))->toBe('400-normal')
        ->and($fonts->file('lato', '../../etc'))->toBeNull()
        ->and($fonts->file('unbekannt', '400-normal'))->toBeNull();

    $metrics = $fonts->metrics('lato', '400-normal');
    expect($metrics['upm'])->toBe(2000)
        ->and($metrics['advances'][ord('A')])->toBeGreaterThan(0)
        ->and($fonts->glyph('lato', '400-normal', ord('A'))['svg'])->toStartWith('<path d="M')
        // „Ä“ ist in Lato zusammengesetzt (A + Trema).
        ->and($fonts->glyph('lato', '400-normal', 0xC4)['svg'])->toContain('<g transform="matrix(');
});

// @hlv editor_print_files
it('zeichnet Text als Pfade, Logos eingebettet und Symbole in Farbe', function (): void {
    $asset = DesignAsset::query()->create(['owner_token' => 'fremd', 'disk' => 'local', 'path' => 'product-designer/logos/a.png', 'original_name' => 'Mein Logo.png', 'mime' => 'image/png', 'size' => 70, 'width' => 1, 'height' => 1, 'rights_confirmed_at' => now()]);
    Storage::disk('local')->put($asset->path, pngBytes());
    $symbol = Symbol::query()->create(['name' => 'Herz', 'svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><path d="M0 0h10v10z"/></svg>']);

    $design = storedDesign(['sides' => [
        'front' => ['background' => '#C00000', 'elements' => [
            textElement(['text' => "Ä\nB", 'color' => '#ffffff', 'rotation' => 10]),
            ['type' => 'logo', 'asset' => $asset->uuid, 'x' => 100, 'y' => 2, 'width' => 10, 'height' => 10, 'rotation' => 0],
            ['type' => 'symbol', 'symbol' => $symbol->id, 'x' => 120, 'y' => 2, 'width' => 10, 'height' => 10, 'rotation' => 0, 'color' => '#1d1d1b'],
        ]],
        'back' => ['background' => '#ffffff', 'elements' => []],
    ]]);

    $print = app(DesignRenderer::class)->render($design, 'front', print: true);
    $document = new DOMDocument;

    expect($document->loadXML($print))->toBeTrue()
        ->and($print)->toContain('width="206mm" height="19mm" viewBox="-2 -2 206 19"')
        ->and($print)->toContain('fill="#c00000"')
        ->and($print)->toContain('<g fill="#ffffff">')
        ->and($print)->toContain('rotate(10 50 8)')
        ->and($print)->toContain('href="data:image/png;base64,'.base64_encode(pngBytes()).'"')
        ->and($print)->toContain('viewBox="0 0 10 10" preserveAspectRatio="xMidYMid meet" overflow="visible" fill="#1d1d1b"><path d="M0 0h10v10z"/>')
        ->and($print)->not->toContain('<text')
        ->and($print)->not->toContain('stroke="#9ca3af"');

    $preview = app(DesignRenderer::class)->render($design, 'front');
    expect($preview)->toContain('viewBox="0 0 202 15"')
        ->and($preview)->toContain('rx="3"')
        ->and($preview)->toContain('stroke="#9ca3af"')
        ->and(DesignRenderer::sides($design))->toBe(['front', 'back']);
});

it('liefert Druckdaten nur im Admin, als SVG je Seite und als ZIP mit Originallogos', function (): void {
    $asset = DesignAsset::query()->create(['owner_token' => 'fremd', 'disk' => 'local', 'path' => 'product-designer/logos/b.png', 'original_name' => 'Firmen logo.png', 'mime' => 'image/png', 'size' => 70, 'rights_confirmed_at' => now()]);
    Storage::disk('local')->put($asset->path, pngBytes());
    $design = storedDesign(frontDocument([textElement(), ['type' => 'logo', 'asset' => $asset->uuid, 'x' => 100, 'y' => 2, 'width' => 10, 'height' => 10]]));

    $this->get('/admin/designer/gestaltungen/'.$design->id.'/druck/front')->assertRedirect();

    $this->actingAs(admin(), 'moonshine');

    $this->get('/admin/designer/gestaltungen/'.$design->id.'/druck/front')
        ->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml')
        ->assertHeader('Content-Disposition', 'attachment; filename="gestaltung-'.$design->number().'-vorderseite.svg"');
    $this->get('/admin/designer/gestaltungen/'.$design->id.'/druck/back')->assertNotFound();
    $this->get('/admin/designer/gestaltungen/'.$design->id.'/vorschau/front')->assertOk()->assertHeader('Content-Disposition', 'inline; filename="'.$design->number().'-front.svg"');

    $response = $this->get('/admin/designer/gestaltungen/'.$design->id.'/druckdaten')->assertOk();
    $zip = new ZipArchive;
    $zip->open($response->baseResponse->getFile()->getPathname());
    $names = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = $zip->getNameIndex($i);
    }

    expect($names)->toBe(['gestaltung-'.$design->number().'-vorderseite.svg', 'logos/Firmen_logo.png'])
        ->and($zip->getFromName('logos/Firmen_logo.png'))->toBe(pngBytes());
    $zip->close();
});

it('zeigt die Gestaltungen in der Bestellansicht im Admin', function (): void {
    $order = Order::factory()->create();
    $item = $order->items()->create(['product_id' => $this->band->id, 'name' => 'Stoffarmband', 'quantity' => 50]);
    $design = storedDesign(frontDocument([textElement()]), ['order_item_id' => $item->id, 'locked_at' => now()]);

    $this->actingAs(admin(), 'moonshine')
        ->get(app(OrderResource::class)->getDetailPageUrl($order->id))
        ->assertOk()
        ->assertSee('Gestaltung '.$design->number(), false)
        ->assertSee('/admin/designer/gestaltungen/'.$design->id.'/druckdaten', false);
});

it('liefert Vorschauen der Gestaltungen als Korrekturabzug an moonshine-order-files', function (): void {
    $order = Order::factory()->create();
    $item = $order->items()->create(['product_id' => $this->band->id, 'name' => 'Stoffarmband', 'quantity' => 50]);
    $design = storedDesign(['sides' => ['front' => ['background' => '#ffffff', 'elements' => [textElement()]], 'back' => ['background' => '#c00000', 'elements' => []]]], ['order_item_id' => $item->id]);

    $generators = iterator_to_array(app()->tagged(ProofGenerator::TAG));
    expect($generators)->toHaveCount(1);

    $files = $generators[0]->files($order);
    expect(array_column($files, 'name'))->toBe(['Gestaltung '.$design->number().' Vorderseite.svg', 'Gestaltung '.$design->number().' Rückseite.svg'])
        ->and($files[0]['mime'])->toBe('image/svg+xml')
        ->and($files[1]['contents'])->toContain('fill="#c00000"');
});
