<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use SchilinskiAlexander\MoonShineProductDesigner\Models\DesignTemplate;
use SchilinskiAlexander\MoonShineProductDesigner\Models\Symbol;
use SchilinskiAlexander\MoonShineProductDesigner\MoonShine\Resources\DesignTemplateResource;
use SchilinskiAlexander\MoonShineProductDesigner\MoonShine\Resources\SymbolResource;

beforeEach(function (): void {
    $this->admin = admin();
    $this->band = bandProduct();
});

/**
 * @param  array<string, mixed>  $overrides
 */
function saveTemplate(array $overrides = [], ?int $id = null): TestResponse
{
    $data = [
        'name' => 'Stoffarmband',
        'is_active' => 1,
        'channels' => ['b2c'],
        'products' => [test()->band->id],
        'feature_text' => 1,
        'feature_logos' => 1,
        'feature_colors' => 0,
        'feature_symbols' => 0,
        'feature_back' => 1,
        'palette' => "#FFFFFF\n#c00000",
        'free_color' => 0,
        'fonts' => ['lato'],
        'max_logos' => 3,
        'max_upload_mb' => 10,
        'sizes' => [
            ['label' => ['de' => 'Erwachsene'], 'width_mm' => '202', 'height_mm' => '15', 'bleed_mm' => '1', 'margin_mm' => '1.5', 'corner_radius_mm' => '0', 'sort' => 1],
        ],
        ...$overrides,
    ];
    $resource = app(DesignTemplateResource::class);

    return test()->actingAs(test()->admin, 'moonshine')->postJson($id === null ? $resource->getRoute('crud.store') : $resource->getRoute('crud.update', $id), $id === null ? $data : [...$data, '_method' => 'PUT']);
}

// @hlv template_admin
it('speichert Vorlagen mit Größen, Funktionen und Zuordnung', function (): void {
    saveTemplate()->assertSuccessful();

    $template = DesignTemplate::query()->with(['sizes', 'products'])->sole();

    expect($template->features)->toBe(['text' => true, 'logos' => true, 'colors' => false, 'symbols' => false, 'back' => true])
        ->and($template->palette)->toBe(['#ffffff', '#c00000'])
        ->and($template->fonts)->toBe(['lato'])
        ->and($template->channels)->toBe(['b2c'])
        ->and($template->products->pluck('id')->all())->toBe([$this->band->id])
        ->and($template->sizes->sole()->displayName())->toBe('Erwachsene (202 × 15 mm)')
        ->and($template->sizes->sole()->margin_mm)->toBe(1.5);

    $this->actingAs($this->admin, 'moonshine')
        ->get(app(DesignTemplateResource::class)->getFormPageUrl($template->id))
        ->assertOk()
        ->assertSee('Freigegebene Funktionen')
        ->assertSee('Rückseite gestaltbar')
        ->assertSee('Farbpalette');

    $this->get('/produkt/stoffarmband')->assertSee('data-product-designer', false);
});

// @hlv template_one_per_product
it('ordnet ein Produkt nur einer Vorlage zu', function (): void {
    saveTemplate()->assertSuccessful();

    saveTemplate(['name' => 'Zweite'])
        ->assertStatus(422)
        ->assertJsonFragment(['Stoffarmband ist bereits der Vorlage „Stoffarmband“ zugeordnet.']);

    // Die eigene Vorlage erneut speichern geht.
    saveTemplate(['name' => 'Umbenannt'], DesignTemplate::query()->sole()->id)->assertOk();
});

// @hlv TEMPLATE_INVALID
it('lehnt ungültige Vorlagen ab', function (): void {
    saveTemplate(['palette' => "#ffffff\nrot"])->assertStatus(422)->assertJsonFragment(['„rot“ ist keine Farbe im Format #rrggbb.']);
    saveTemplate(['fonts' => ['comic-sans']])->assertStatus(422)->assertJsonValidationErrors('fonts.0');
    saveTemplate(['channels' => ['b2x']])->assertStatus(422)->assertJsonValidationErrors('channels.0');
    saveTemplate(['sizes' => []])->assertStatus(422)->assertJsonValidationErrors('sizes');

    expect(DesignTemplate::query()->count())->toBe(0);
});

// @hlv SYMBOL_INVALID
it('speichert Symbole bereinigt und lehnt Nicht-SVG ab', function (): void {
    $resource = app(SymbolResource::class);

    $this->actingAs($this->admin, 'moonshine')->postJson($resource->getRoute('crud.store'), [
        'name' => 'Herz',
        'svg_file' => UploadedFile::fake()->createWithContent('herz.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>x()</script><path d="M0 0h1"/></svg>'),
        'is_active' => 1,
    ])->assertSuccessful();

    expect(Symbol::query()->sole()->svg)->toBe('<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0h1"/></svg>');

    $this->actingAs($this->admin, 'moonshine')->postJson($resource->getRoute('crud.store'), [
        'name' => 'Kaputt',
        'svg' => '<html>nein</html>',
    ])->assertStatus(422)->assertJsonFragment(['Das ist kein verwendbares SVG.']);
});
